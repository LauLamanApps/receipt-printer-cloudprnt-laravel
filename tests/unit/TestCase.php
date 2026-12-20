<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel;

use Illuminate\Testing\TestResponse;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\CloudPrntServiceProvider;
use LauLamanApps\ReceiptPrinter\Laravel\ReceiptPrinterServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

/** Runs on SQLite in memory, or on another database with DB_CONNECTION, DB_HOST and so on. */
abstract class TestCase extends OrchestraTestCase
{
    protected const MAC = '00:11:62:aa:bb:cc';

    /** @var array<string, mixed> */
    protected array $config = ['username' => 'printer', 'password' => 's3cret'];

    protected function getPackageProviders($app): array
    {
        return [CloudPrntServiceProvider::class, ReceiptPrinterServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        if (getenv('DB_CONNECTION') === false) {
            $app['config']->set('database.default', 'testing');
        }
        $app['config']->set('receipt-printer-cloudprnt', $this->config + require __DIR__ . '/../../config/receipt-printer-cloudprnt.php');
        $app['config']->set('receipt-printer.printers', [
            'front_desk' => [
                'model' => 'mC-Print2',
                'paper' => 'small',
                'transport' => ['type' => 'cloudprnt', 'mac' => self::MAC],
            ],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->withBasicAuth('printer', 's3cret');
    }

    /** @param array<string, mixed> $data */
    protected function poll(array $data = []): TestResponse
    {
        return $this->postJson('/cloudprnt', $data + ['printerMAC' => self::MAC, 'statusCode' => '200%20OK']);
    }

    /** @param array<string, mixed> $query */
    protected function download(array $query = []): TestResponse
    {
        return $this->get('/cloudprnt?' . http_build_query($query + ['mac' => self::MAC]));
    }

    /** @param array<string, mixed> $query */
    protected function confirm(array $query = []): TestResponse
    {
        return $this->delete('/cloudprnt?' . http_build_query($query + ['mac' => self::MAC, 'code' => '200%20OK']));
    }
}
