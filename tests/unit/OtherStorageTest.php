<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use LauLamanApps\ReceiptPrinter\Application\Printer;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Event\JobQueued;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\InMemoryPrinterRepository;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterRepositoryInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\InMemoryPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use LauLamanApps\ReceiptPrinter\Domain\ReceiptBuilder;
use PHPUnit\Framework\Attributes\Test;

final class OtherStorageTest extends TestCase
{
    private static string $dir;

    protected function defineEnvironment($app): void
    {
        self::$dir = sys_get_temp_dir() . '/cloudprnt-laravel-' . uniqid();
        $this->config += ['queue' => 'filesystem', 'queue_dir' => self::$dir, 'route' => 'api/printers'];
        parent::defineEnvironment($app);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(self::$dir);
        parent::tearDown();
    }

    #[Test]
    public function itKeepsJobsInFilesWithoutAnyTables(): void
    {
        $this->app->make(Printer::class)->print(ReceiptBuilder::create()->text('In a file')->build());

        $this->postJson('/api/printers', ['printerMAC' => self::MAC])->assertOk()->assertJson(['jobReady' => true]);
        $this->assertStringContainsString('In a file', (string) $this->get('/api/printers?mac=' . self::MAC)->getContent());
        $this->postJson('/cloudprnt')->assertNotFound();
        $this->assertFalse(Schema::hasTable('cloudprnt_print_jobs'));
        $this->assertFalse(Schema::hasTable('cloudprnt_printers'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/Printers are not remembered/');
        $this->app->make(PrinterRepositoryInterface::class);
    }

    #[Test]
    public function itUsesYourOwnQueueAndStillSendsEvents(): void
    {
        $this->app->instance(InMemoryPrintJobQueue::class, $queue = new InMemoryPrintJobQueue());
        $this->app['config']->set('receipt-printer-cloudprnt.queue', InMemoryPrintJobQueue::class);
        Event::fake();

        $this->app->make(Printer::class)->print(ReceiptBuilder::create()->text('Hi')->build());

        Event::assertDispatched(JobQueued::class);
        $this->assertNotNull($queue->peek(self::MAC));
    }

    #[Test]
    public function itExplainsAnUnknownQueue(): void
    {
        $this->app['config']->set('receipt-printer-cloudprnt.queue', InMemoryPrinterRepository::class);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/cloudprnt\.queue" must be a class that implements/');
        $this->app->make(PrintJobQueueInterface::class);
    }

    #[Test]
    public function itRemembersPrintersInYourOwnRepository(): void
    {
        $this->app->instance(InMemoryPrinterRepository::class, $printers = new InMemoryPrinterRepository());
        $this->app['config']->set('receipt-printer-cloudprnt.printers', InMemoryPrinterRepository::class);

        $this->postJson('/api/printers', ['printerMAC' => self::MAC])->assertOk();

        $this->assertNotNull($printers->findByMac(self::MAC));
    }
}
