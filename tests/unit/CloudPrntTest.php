<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel;

use Illuminate\Support\Facades\Event;
use LauLamanApps\ReceiptPrinter\Application\Printer;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobFailed;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobPrinted;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobQueued;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterDetected;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\PrinterStatusChanged;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database\CloudPrntJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterRepositoryInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\ReceiptPrinterFactory;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobStatus;
use LauLamanApps\ReceiptPrinter\Domain\ReceiptBuilder;
use LauLamanApps\ReceiptPrinter\StarMicronics\Image\ImageFetcher;
use PHPUnit\Framework\Attributes\Test;

final class CloudPrntTest extends TestCase
{
    #[Test]
    public function itPrintsThroughTheFullRoundTrip(): void
    {
        $this->app->make(Printer::class)->print(ReceiptBuilder::create()->text('CloudPRNT test')->cut()->build());

        $token = $this->poll()->assertOk()
            ->assertJson(['jobReady' => true, 'mediaTypes' => ['application/vnd.star.starprnt'], 'deleteMethod' => 'DELETE'])
            ->json('jobToken');

        $download = $this->download(['token' => $token])->assertOk()->assertHeader('Content-Type', 'application/vnd.star.starprnt');
        $this->assertStringContainsString('CloudPRNT test', (string) $download->getContent());
        $this->assertSame(PrintJobStatus::DOWNLOADED, CloudPrntJob::query()->sole()->status);

        $this->confirm(['token' => $token])->assertOk();

        $job = CloudPrntJob::query()->sole();
        $this->assertSame(PrintJobStatus::PRINTED, $job->status);
        $this->assertSame('200 OK', $job->result_code);
        $this->assertNotNull($job->completed_at);
        $this->assertArrayNotHasKey('payload', $job->toArray());
        $this->poll()->assertJson(['jobReady' => false]);
        $this->download()->assertNotFound();
    }

    #[Test]
    public function itPrintsToAPrinterThatOnlyPolled(): void
    {
        // An idle printer is asked what it is, and answers on its next poll.
        $requests = $this->poll()->json('clientAction');
        $this->assertNotEmpty($requests);
        $this->poll(['clientAction' => array_map(static fn (array $action): array => [
            'request' => $action['request'],
            'result' => match ($action['request']) {
                'ClientType' => 'Star mC-Print3',
                'ClientVersion' => '3.8',
                'Encodings' => 'application/vnd.star.starprnt; text/plain',
                'PageInfo' => ['paperWidth' => 80, 'printWidth' => 72, 'horizontalResolution' => 8, 'verticalResolution' => 8],
                default => '',
            },
        ], $requests)])->assertOk();

        $printer = $this->app->make(PrinterRepositoryInterface::class)->findByMac(self::MAC);
        $this->assertNotNull($printer);
        $this->app->make(ReceiptPrinterFactory::class)->create($printer)->print(ReceiptBuilder::create()->text('Hi')->build());

        $this->assertStringContainsString('Hi', (string) $this->download()->getContent());
    }

    #[Test]
    public function itUsesTheImageSettingsOfTheLaravelPackage(): void
    {
        $fetcher = new class implements ImageFetcher {
            public function fetch(string $url): string
            {
                throw new \RuntimeException("Fetched {$url}");
            }
        };
        $this->app->instance(ImageFetcher::class, $fetcher);
        $this->poll();
        $printer = $this->app->make(PrinterRepositoryInterface::class)->findByMac(self::MAC);
        $printer->configure('mC-Print2', \LauLamanApps\ReceiptPrinter\Domain\Enum\PaperWidth::SMALL);

        $this->expectExceptionMessage('Fetched https://example.com/logo.png');
        $this->app->make(ReceiptPrinterFactory::class)->create($printer)
            ->print(ReceiptBuilder::create()->imageUrl('https://example.com/logo.png')->build());
    }

    #[Test]
    public function itSendsLaravelEvents(): void
    {
        $this->app->make(PrintJobQueueInterface::class); // also when resolved before the fake
        Event::fake();

        $this->app->make(Printer::class)->print(ReceiptBuilder::create()->text('Hi')->build());
        $this->poll();
        $this->poll(['statusCode' => '410%20Out%20of%20paper']);
        $this->confirm();

        Event::assertDispatched(PrinterDetected::class);
        Event::assertDispatched(PrinterStatusChanged::class, static fn (PrinterStatusChanged $event): bool => $event->statusCode === '410 Out of paper');
        Event::assertDispatched(JobQueued::class);
        Event::assertDispatched(JobPrinted::class, static fn (JobPrinted $event): bool => $event->job->printerMac === self::MAC);
    }

    #[Test]
    public function aListenerCanPrintAFailedJobAgain(): void
    {
        Event::listen(function (JobFailed $event): void {
            $this->app->make(PrintJobQueueInterface::class)->enqueue($event->job->retry());
        });
        $this->app->make(Printer::class)->print(ReceiptBuilder::create()->text('Again')->build());
        $first = $this->poll()->json('jobToken');

        $this->confirm(['token' => $first, 'code' => '520%20Download%20timeout']);

        $second = $this->poll()->assertJson(['jobReady' => true])->json('jobToken');
        $this->assertNotSame($first, $second);
        $this->assertSame(PrintJobStatus::FAILED, CloudPrntJob::query()->where('token', $first)->sole()->status);
    }

    #[Test]
    public function itRejectsAnInvalidPollBody(): void
    {
        $this->call('POST', '/cloudprnt', server: ['PHP_AUTH_USER' => 'printer', 'PHP_AUTH_PW' => 's3cret'], content: 'not-json')
            ->assertStatus(400);
    }

    #[Test]
    public function itIgnoresQueryParametersThatAreNotText(): void
    {
        $this->download(['mac' => ['a'], 'token' => ['b']])->assertNotFound();
    }

    #[Test]
    public function itGeneratesCertificatesAndReusesTheAuthority(): void
    {
        $dir = sys_get_temp_dir() . '/cloudprnt-laravel-' . uniqid();
        $command = 'receipt-printer:cloudprnt:certificate';
        try {
            $this->artisan($command, ['hosts' => ['printers.example.com'], '--dir' => $dir])->assertSuccessful();
            $authority = file_get_contents($dir . '/ca.pem');
            $server = file_get_contents($dir . '/server.pem');
            $this->assertSame(1, openssl_x509_verify($server, $authority));
            $this->assertSame(0600, fileperms($dir . '/ca.key') & 0777);
            $this->assertSame(0600, fileperms($dir . '/server.key') & 0777);

            $this->artisan($command, ['hosts' => ['10.0.0.5'], '--dir' => $dir])->assertSuccessful();
            $this->assertStringEqualsFile($dir . '/ca.pem', $authority);
            $this->assertStringNotEqualsFile($dir . '/server.pem', $server);

            $this->artisan($command, ['hosts' => ['10.0.0.5'], '--dir' => $dir, '--days' => 'x'])->assertFailed();
            unlink($dir . '/ca.key');
            $this->artisan($command, ['hosts' => ['10.0.0.5'], '--dir' => $dir])->assertFailed();
            $this->assertStringEqualsFile($dir . '/ca.pem', $authority);
        } finally {
            array_map(unlink(...), glob($dir . '/{,.}[!.]*', \GLOB_BRACE) ?: []);
            rmdir($dir);
        }
    }
}
