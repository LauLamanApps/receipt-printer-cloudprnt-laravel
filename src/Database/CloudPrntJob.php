<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database;

use Illuminate\Database\Eloquent\Model;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobStatus;

/**
 * A CloudPRNT job in the database. The auto-increment id gives the order; the
 * row is kept as history once the printer confirms.
 *
 * @property-read int $id
 * @property-read string $token
 * @property-read string $printer_mac
 * @property-read string $media_type
 * @property-read PrintJobStatus $status
 * @property-read \Carbon\CarbonImmutable $created_at
 * @property-read \Carbon\CarbonImmutable|null $downloaded_at
 * @property-read \Carbon\CarbonImmutable|null $completed_at
 * @property-read string|null $result_code the result the printer reported, e.g. "200 OK"
 */
final class CloudPrntJob extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['payload'];

    protected $casts = [
        'status' => PrintJobStatus::class,
        'created_at' => 'immutable_datetime',
        'downloaded_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
    ];

    public function getTable(): string
    {
        return config('receipt-printer-cloudprnt.tables.print_job');
    }

    public function getConnectionName(): ?string
    {
        return config('receipt-printer-cloudprnt.connection');
    }

    public function toPrintJob(): PrintJob
    {
        return new PrintJob(
            token: $this->token,
            printerMac: $this->printer_mac,
            payload: (string) base64_decode($this->getAttribute('payload'), true),
            mediaType: $this->media_type,
        );
    }
}
