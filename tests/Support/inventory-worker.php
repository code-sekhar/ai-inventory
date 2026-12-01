<?php

use App\CompanyContext;
use App\InventoryService;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (getenv('PHASE2_POSTGRES_TEST') !== '1' || DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'phase2_concurrency' || (int) config('database.connections.pgsql.port') !== 55439) {
    fwrite(STDERR, 'Refusing a non-disposable concurrency database.');
    exit(2);
}
$input = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$context = app(CompanyContext::class);
$context->company = Company::findOrFail($input['company_id']);
$context->membership = Membership::where('company_id', $input['company_id'])->where('user_id', $input['user_id'])->firstOrFail();
setPermissionsTeamId($input['company_id']);
$user = User::findOrFail($input['user_id']);
$pid = DB::selectOne('SELECT pg_backend_pid() AS pid')->pid;
file_put_contents($argv[2], json_encode(['pid' => $pid], JSON_THROW_ON_ERROR));
try {
    $service = app(InventoryService::class);
    $doc = $input['operation'] === 'draft' ? $service->draft($user, $input['payload']) : $service->post($user, $input['document_id']);
    echo json_encode(['status' => 'ok', 'document_id' => $doc->id], JSON_THROW_ON_ERROR);
} catch (ValidationException $exception) {
    echo json_encode(['status' => 'rejected', 'errors' => $exception->errors()], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode(['status' => 'error', 'class' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR);
    exit(1);
}
