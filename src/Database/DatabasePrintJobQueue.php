<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobStatus;

/**
 * Keeps jobs in the database and serves them oldest-first per printer.
 * Completed jobs stay in the table as history; call purgeCompleted()
 * periodically to keep it small.
 */
final readonly class DatabasePrintJobQueue implements PrintJobQueueInterface
{
    public function enqueue(PrintJob $job): void
    {
        CloudPrntJob::query()->create([
            'token' => $job->token,
            'printer_mac' => $job->printerMac,
            'media_type' => $job->mediaType,
            'payload' => base64_encode($job->payload),
            'status' => PrintJobStatus::QUEUED,
            'created_at' => new \DateTimeImmutable(),
        ]);
    }

    public function peek(string $printerMac): ?PrintJob
    {
        return CloudPrntJob::query()
            ->where('printer_mac', $printerMac)
            ->whereIn('status', PrintJobStatus::open())
            ->orderBy('id')
            ->first()
            ?->toPrintJob();
    }

    public function find(string $printerMac, string $token): ?PrintJob
    {
        return $this->findOpen($printerMac, $token)?->toPrintJob();
    }

    public function markDownloaded(string $printerMac, string $token): ?PrintJob
    {
        $job = $this->findOpen($printerMac, $token);
        $job?->update(['status' => PrintJobStatus::DOWNLOADED, 'downloaded_at' => new \DateTimeImmutable()]);

        return $job?->toPrintJob();
    }

    public function complete(string $printerMac, string $token, bool $success, string $resultCode): ?PrintJob
    {
        $job = $this->findOpen($printerMac, $token);
        $job?->update([
            'status' => $success ? PrintJobStatus::PRINTED : PrintJobStatus::FAILED,
            'completed_at' => new \DateTimeImmutable(),
            'result_code' => $resultCode,
        ]);

        return $job?->toPrintJob();
    }

    public function remove(string $printerMac, string $token): ?PrintJob
    {
        $job = $this->findOpen($printerMac, $token);
        $job?->delete();

        return $job?->toPrintJob();
    }

    /**
     * Delete printed and failed jobs completed before the given moment.
     *
     * @return int number of deleted jobs
     */
    public function purgeCompleted(\DateTimeInterface $before): int
    {
        return CloudPrntJob::query()->where('completed_at', '<', $before)->delete();
    }

    private function findOpen(string $printerMac, string $token): ?CloudPrntJob
    {
        return CloudPrntJob::query()
            ->where('printer_mac', $printerMac)
            ->where('token', $token)
            ->whereIn('status', PrintJobStatus::open())
            ->first();
    }
}
