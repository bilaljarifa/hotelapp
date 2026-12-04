<?php

use App\Services\BookingService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('local') || DB::connection()->getDriverName() !== 'mysql') {
    throw new RuntimeException('This integration check requires a local MySQL development database.');
}

if (($argv[1] ?? '') === 'worker') {
    echo "READY\n";
    flush();
    try {
        app(BookingService::class)->book((int) $argv[2], (int) $argv[3], (int) $argv[4], $argv[5], $argv[6]);
        echo "BOOKED\n";
    } catch (HttpExceptionInterface $exception) {
        if ($exception->getStatusCode() !== 409) {
            throw $exception;
        }
        echo "CONFLICT\n";
    }
    exit;
}

$hotel = DB::table('hotels')->insertGetId(['name'=>'Concurrency fixture','slug'=>'race-'.bin2hex(random_bytes(8)),'city'=>'Rabat']);
$workers = [];
try {
    $guest = DB::table('guests')->insertGetId(['hotel_id'=>$hotel,'name'=>'Race fixture']);
    $type = DB::table('room_types')->insertGetId(['hotel_id'=>$hotel,'name'=>'Single','rate_centimes'=>50000]);
    $room = DB::table('rooms')->insertGetId(['hotel_id'=>$hotel,'room_type_id'=>$type,'number'=>'101','status'=>'available']);
    // Hold the common room row until both independent PHP processes are ready to book.
    DB::beginTransaction();
    DB::table('rooms')->where('id',$room)->lockForUpdate()->first();
    for ($i = 0; $i < 2; $i++) {
        $worker = new Process([PHP_BINARY,__FILE__,'worker',(string)$hotel,(string)$guest,(string)$room,today()->addDay()->toDateString(),today()->addDays(3)->toDateString()]);
        $worker->start();
        $workers[] = $worker;
    }
    $deadline = microtime(true) + 15;
    foreach ($workers as $worker) {
        while (!str_contains($worker->getOutput(),'READY') && $worker->isRunning() && microtime(true) < $deadline) {
            usleep(20000);
        }
        if (!str_contains($worker->getOutput(),'READY')) {
            throw new RuntimeException('Worker failed to reach the booking operation: '.$worker->getErrorOutput());
        }
    }
    DB::commit();
    $results = [];
    foreach ($workers as $worker) {
        if ($worker->wait() !== 0) {
            throw new RuntimeException($worker->getErrorOutput());
        }
        $results[] = trim(substr($worker->getOutput(),strlen("READY\n")));
    }
    sort($results);
    if ($results !== ['BOOKED','CONFLICT'] || DB::table('reservations')->where('hotel_id',$hotel)->count() !== 1) {
        throw new RuntimeException('Unexpected race result: '.implode(', ', $results));
    }
    echo "PASS: two independent connections, one confirmed booking, one conflict.\n";
} finally {
    if (DB::transactionLevel()) {
        DB::rollBack();
    }
    foreach ($workers as $worker) {
        if ($worker->isRunning()) {
            $worker->stop();
        }
    }
    foreach (['reservations','rooms','room_types','guests'] as $table) {
        DB::table($table)->where('hotel_id',$hotel)->delete();
    }
    DB::table('hotels')->where('id',$hotel)->delete();
}
