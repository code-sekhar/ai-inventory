<?php

namespace App\Http\Controllers;

use App\Http\Requests\ServiceRequest;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\CustomerDevice;
use App\Models\ServicePhoto;
use App\ServiceAccess;
use App\ServiceFinance;
use App\ServiceParts;
use App\ServiceRead;
use App\ServiceWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ServiceController extends Controller
{
    public function __construct(private ServiceWorkflow $workflow, private ServiceParts $parts, private ServiceFinance $finance, private ServiceRead $read, private ServiceAccess $scope) {}

    public function index(Request $r): Response
    {
        return Inertia::render('service/index', $this->read->index($r));
    }

    public function create(Request $r): Response
    {
        $this->scope->access->allow($r->user(), 'service.intake');

        return Inertia::render('service/intake', ['options' => $this->read->options($r->user())]);
    }

    public function store(ServiceRequest $r): RedirectResponse
    {
        $job = $this->workflow->intake($r->user(), $r->validated());

        return to_route('service.show', $job->id)->with('success', 'Device intake recorded. Customer acknowledgement is staff-recorded.');
    }

    public function show(Request $r, int $id): Response
    {
        return Inertia::render('service/detail', $this->read->detail($r, $id));
    }

    public function action(ServiceRequest $r, int $id, string $action): RedirectResponse
    {
        $data = $r->validated();
        $job = match ($action) {
            'reserve','release','consume','part-return','install' => $this->parts->action($r->user(), $id, $action, $data),'deposit','deposit-release','invoice' => $this->finance->action($r->user(), $id, $action, $data),'photos' => $this->workflow->photos($r->user(), $id, $data),default => $this->workflow->action($r->user(), $id, $action, $data)
        };

        return to_route('service.show', $job->id)->with('success', 'Service action recorded. History retained.');
    }

    public function products(Request $r): JsonResponse
    {
        return response()->json($this->read->products($r));
    }

    public function credits(Request $r): JsonResponse
    {
        $job = $this->scope->job($r->user(), (int) $r->job_id, 'service.deposits');
        $this->scope->access->allow($r->user(), 'service.finance.view', $job->branch_id);

        return response()->json(CustomerCollection::where('company_id', $job->company_id)->where('branch_id', $job->branch_id)->where('customer_id', $job->customer_id)->where('state', 'posted')->whereLike('reference', '%'.mb_substr((string) $r->search, 0, 160).'%')->latest('id')->paginate(30, ['id', 'reference', 'method', 'unallocated_amount']));
    }

    public function devices(Request $r): JsonResponse
    {
        $this->scope->access->allow($r->user(), 'service.intake');
        $customer = $this->scope->access->record(Customer::class, (int) $r->customer_id);

        return response()->json(CustomerDevice::where('company_id', $customer->company_id)->where('customer_id', $customer->id)->latest('id')->paginate(30, ['id', 'device_type', 'brand', 'model', 'serial']));
    }

    public function serials(Request $r, int $id): JsonResponse
    {
        return response()->json($this->read->serials($r, $id));
    }

    public function photo(Request $r, int $id): BinaryFileResponse
    {
        $photo = $this->scope->access->record(ServicePhoto::class, $id);
        $this->scope->job($r->user(), $photo->job_id);
        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return response()->file(Storage::disk('local')->path($photo->path), ['Content-Type' => $photo->mime, 'Content-Disposition' => 'inline; filename="intake-photo-'.$photo->id.'.'.match ($photo->mime) {
            'image/png' => 'png','image/webp' => 'webp',default => 'jpg'
        }.'"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'])->setPrivate();
    }

    public function card(Request $r, int $id): Response
    {
        $job = $this->scope->job($r->user(), $id, 'service.print');

        return Inertia::render('service/card', ['reference' => $job->reference, 'snapshot' => $job->intake_snapshot]);
    }

    public function reports(Request $r): Response
    {
        return Inertia::render('service/reports',$this->read->report($r));
    }
}
