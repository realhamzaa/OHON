<?php

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Services\CampaignService;
use App\Modules\Core\Models\Organization;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!app()->environment('testing') || DB::connection()->getDatabaseName() !== 'ohon_customize_concurrency_test'
    || (string) config('database.connections.pgsql.port') !== '55439'
    || !in_array(config('database.connections.pgsql.host'), ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Use the dedicated isolated PostgreSQL concurrency database.');
}

if (isset($argv[1])) {
    $campaigns = app(CampaignService::class);
    for ($i = 0; $i < 30; $i++) {
        $campaigns->create($argv[1], 'Synthetic concurrent campaign '.$argv[2].'-'.$i);
    }
    exit(0);
}

$organization = Organization::create(['name' => 'Concurrency Test', 'slug' => 'concurrency-'.Str::random(8)]);
Campaign::create(['organization_id' => $organization->id, 'name' => 'Historical collision', 'code' => 'CMP-000001']);
$workers = [];
foreach (range(1, 4) as $index) {
    $worker = new Process([PHP_BINARY, __FILE__, $organization->id, (string) $index], base_path(), timeout: 90);
    $worker->start();
    $workers[] = $worker;
}
foreach ($workers as $worker) {
    $worker->wait();
    if (!$worker->isSuccessful()) {
        throw new RuntimeException($worker->getErrorOutput().$worker->getOutput());
    }
}
$references = Campaign::where('organization_id', $organization->id)->orderBy('code')->pluck('code')->all();
$expected = array_map(fn ($number) => sprintf('CMP-%06d', $number), range(1, 121));
if ($expected !== $references) {
    throw new RuntimeException('The real concurrent transactions did not produce a unique continuous sequence.');
}
echo json_encode(['workers' => count($workers), 'created' => 120, 'unique' => count(array_unique($references)),
    'legacy_code' => $references[0], 'last' => end($references)], JSON_THROW_ON_ERROR), PHP_EOL;
