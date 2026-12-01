<?php

use App\CompanyContext;
use App\InventoryService;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use App\PurchasingService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (getenv('PHASE3_POSTGRES_TEST') !== '1' || DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase3_concurrency' || (int) config('database.connections.pgsql.port') !== 55439) {
    fwrite(STDERR, 'Refusing non-disposable purchasing database.');
    exit(2);
}
$input = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$context = app(CompanyContext::class);
$context->company = Company::findOrFail($input['company_id']);
$context->membership = Membership::where('company_id', $context->company->id)->where('user_id', $input['user_id'])->sole();
setPermissionsTeamId($context->company->id);
$user = User::findOrFail($input['user_id']);
file_put_contents($argv[2], json_encode(['pid' => DB::selectOne('SELECT pg_backend_pid() AS pid')->pid], JSON_THROW_ON_ERROR));
try {
    $service = app(PurchasingService::class);
    $result = match ($input['operation']) {
        'receipt.post' => app(InventoryService::class)->post($user, $input['id']),
        'bill.post' => $service->billAction($user, $input['id'], 'post', null),
        'allocate' => $service->allocate($user, $input['id'], $input['data']),
        'payment.create' => $service->payment($user, $input['data']),
    };
    echo json_encode(['status' => 'ok', 'id' => $result->id], JSON_THROW_ON_ERROR);
} catch (ValidationException $exception) {
    echo json_encode(['status' => 'rejected', 'errors' => $exception->errors()], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode(['status' => 'error', 'class' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR);
    exit(1);
}
