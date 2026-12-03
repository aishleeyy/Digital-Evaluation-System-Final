<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
file_put_contents($argv[3].'.ready', 'ready');
$deadline = microtime(true) + 15;
while (!is_file($argv[4])) {
    if (microtime(true) > $deadline) throw new RuntimeException('Spin test barrier timed out.');
    usleep(10000);
}
$request = Illuminate\Http\Request::create('/api/spin', 'POST', ['code' => $argv[1]], server: [
    'HTTP_ACCEPT' => 'application/json', 'HTTP_X_PARTICIPANT_SESSION' => $argv[2],
]);
$response = $kernel->handle($request);
echo json_encode(['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true)]);
$kernel->terminate($request, $response);
