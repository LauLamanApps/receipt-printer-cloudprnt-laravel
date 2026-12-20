<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database\CloudPrntJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database\DatabasePrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterDetails;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterRepositoryInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\PollRequest;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\Domain\Enum\PaperWidth;
use PHPUnit\Framework\Attributes\Test;

final class DatabaseStorageTest extends TestCase
{
    private DatabasePrintJobQueue $queue;
    private PrinterRepositoryInterface $printers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queue = $this->app->make(DatabasePrintJobQueue::class);
        $this->printers = $this->app->make(PrinterRepositoryInterface::class);
    }

    #[Test]
    public function itKeepsLargeBinaryJobsIntact(): void
    {
        $payload = implode('', array_map(chr(...), range(0, 255))) . random_bytes(200_000);
        $this->queue->enqueue($job = PrintJob::create(self::MAC, $payload));

        $this->assertEquals($job, $this->queue->peek(self::MAC));
        $this->assertEquals($job, $this->queue->markDownloaded(self::MAC, $job->token));
    }

    #[Test]
    public function itServesJobsInOrderPerPrinter(): void
    {
        $this->queue->enqueue($first = PrintJob::create(self::MAC, '1'));
        $this->queue->enqueue($other = PrintJob::create('00:11:62:00:00:01', 'other'));
        $this->queue->enqueue($second = PrintJob::create(self::MAC, '2'));

        $this->assertEquals($first, $this->queue->peek(self::MAC));
        $this->assertNull($this->queue->find(self::MAC, $other->token));
        $this->assertEquals($first, $this->queue->complete(self::MAC, $first->token, false, '410 Out of paper'));
        $this->assertNull($this->queue->complete(self::MAC, $first->token, true, '200 OK'));
        $this->assertNull($this->queue->markDownloaded(self::MAC, $first->token));
        $this->assertEquals($second, $this->queue->peek(self::MAC));
        $this->assertEquals($second, $this->queue->remove(self::MAC, $second->token));
        $this->assertNull($this->queue->peek(self::MAC));
        $this->assertEquals($other, $this->queue->peek('00:11:62:00:00:01'));
    }

    #[Test]
    public function itOnlyDeletesOldCompletedJobs(): void
    {
        foreach (['old', 'new', 'open'] as $token) {
            $this->queue->enqueue(new PrintJob($token, self::MAC, 'x'));
        }
        $this->queue->complete(self::MAC, 'old', true, '200 OK');
        $this->queue->complete(self::MAC, 'new', true, '200 OK');
        CloudPrntJob::query()->where('token', 'old')->update(['completed_at' => now()->subDays(31)]);

        $this->assertSame(1, $this->queue->purgeCompleted(now()->subDays(30)));
        $this->assertSame(['new', 'open'], CloudPrntJob::query()->orderBy('id')->pluck('token')->all());
    }

    #[Test]
    public function itStoresEveryPropertyOfAPrinter(): void
    {
        $printer = new CloudPrntPrinter(
            new PollRequest('00-11-62-AA-BB-CC', '410 Out of paper', true, '23 6 0 0 0 8 0 0 0 ', 'unique'),
            new \DateTimeImmutable('2026-01-02 03:04:05')
        );
        $printer->rename('Kassa één');
        $printer->markIdentificationRequested(new \DateTimeImmutable('2026-01-02 03:04:06'));
        $printer->recordDetails(
            new PrinterDetails('Star mC-Print2', '3.8', ['application/vnd.star.starprnt', 'text/plain'], 57.5, 48.0),
            new \DateTimeImmutable('2026-01-02 03:04:07')
        );
        $printer->configure('TSP650 II', PaperWidth::LARGE);
        foreach ((new \ReflectionClass($printer))->getProperties() as $property) {
            $this->assertNotNull($property->getValue($printer), $property->getName());
        }

        $this->printers->save($printer);

        $stored = $this->printers->findByMac(self::MAC);
        $this->assertNotSame($printer, $stored);
        $this->assertEquals($printer, $stored);
        $this->assertEquals([$printer], $this->printers->all());
    }

    #[Test]
    public function aPollDoesNotUndoChangesMadeInTheMeantime(): void
    {
        $this->poll();
        $duringPoll = $this->printers->findByMac(self::MAC);

        $printer = $this->printers->findByMac(self::MAC);
        $printer->rename('Front desk');
        $this->printers->save($printer);

        $duringPoll->recordPoll(new PollRequest(self::MAC, '410 Out of paper'));
        $this->printers->save($duringPoll);

        $stored = $this->printers->findByMac(self::MAC);
        $this->assertSame('Front desk', $stored->getName());
        $this->assertSame('410 Out of paper', $stored->getStatusCode());
    }

    #[Test]
    public function itAcceptsTwoFirstPollsAtTheSameTime(): void
    {
        $this->printers->save(new CloudPrntPrinter(new PollRequest(self::MAC)));
        $this->printers->save(new CloudPrntPrinter(new PollRequest(self::MAC, '410 Out of paper')));

        $this->assertCount(1, $this->printers->all());
        $this->assertSame('410 Out of paper', $this->printers->findByMac(self::MAC)?->getStatusCode());
    }
}
