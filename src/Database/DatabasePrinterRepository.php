<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\CloudPrntPrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterRepositoryInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\MacAddress;

/**
 * Stores every property of CloudPrntPrinter in its own column. That class is in
 * the framework-agnostic package, so it cannot be an Eloquent model.
 */
final readonly class DatabasePrinterRepository implements PrinterRepositoryInterface
{
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    /** Property => [column, type] */
    private const COLUMNS = [
        'mac' => ['mac', 'string'],
        'name' => ['name', 'string'],
        'uniqueId' => ['unique_id', 'string'],
        'statusCode' => ['status_code', 'string'],
        'rawStatus' => ['raw_status', 'string'],
        'printingInProgress' => ['printing_in_progress', 'bool'],
        'firstSeenAt' => ['first_seen_at', 'date'],
        'lastSeenAt' => ['last_seen_at', 'date'],
        'clientType' => ['client_type', 'string'],
        'clientVersion' => ['client_version', 'string'],
        'mediaTypes' => ['media_types', 'string'],
        'paperWidthMm' => ['paper_width_mm', 'float'],
        'printWidthMm' => ['print_width_mm', 'float'],
        'detailsRequestedAt' => ['details_requested_at', 'date'],
        'detailsReceivedAt' => ['details_received_at', 'date'],
        'model' => ['model', 'string'],
        'configuredPaperWidthMm' => ['configured_paper_width_mm', 'int'],
    ];

    /** @var \WeakMap<CloudPrntPrinter, array<string, scalar|null>> what is stored for each printer in use */
    private \WeakMap $stored;

    public function __construct(
        private ConnectionResolverInterface $connections,
        private ?string $connection = null,
        private string $table = 'cloudprnt_printers',
    ) {
        $this->stored = new \WeakMap();
    }

    public function findByMac(string $mac): ?CloudPrntPrinter
    {
        $row = $this->query()->where('mac', MacAddress::normalize($mac))->first();

        return $row === null ? null : $this->toPrinter((array) $row);
    }

    public function all(): array
    {
        return $this->query()->orderBy('first_seen_at')->orderBy('mac')->get()
            ->map(fn (object $row): CloudPrntPrinter => $this->toPrinter((array) $row))
            ->values()
            ->all();
    }

    public function save(CloudPrntPrinter $printer): void
    {
        $row = $this->toRow($printer);

        if (!isset($this->stored[$printer])) {
            // Not a plain insert: two first polls can arrive at the same time.
            $this->query()->upsert([$row], ['mac']);
        } else {
            // Only what changed, so a poll does not undo a new name given in the meantime.
            $changes = array_filter(
                $row,
                fn (mixed $value, string $column): bool => $value !== $this->stored[$printer][$column],
                \ARRAY_FILTER_USE_BOTH
            );
            if ($changes !== []) {
                $this->query()->where('mac', $row['mac'])->update($changes);
            }
        }

        $this->stored[$printer] = $row;
    }

    /** @param array<string, mixed> $row */
    private function toPrinter(array $row): CloudPrntPrinter
    {
        $class = new \ReflectionClass(CloudPrntPrinter::class);
        $printer = $class->newInstanceWithoutConstructor();

        foreach (self::COLUMNS as $property => [$column, $type]) {
            $value = $row[$column];
            $class->getProperty($property)->setValue($printer, $value === null ? null : match ($type) {
                'string' => (string) $value,
                'bool' => (bool) $value,
                'int' => (int) $value,
                'float' => (float) $value,
                'date' => new \DateTimeImmutable($value),
            });
        }
        $this->stored[$printer] = $this->toRow($printer);

        return $printer;
    }

    /** @return array<string, scalar|null> */
    private function toRow(CloudPrntPrinter $printer): array
    {
        $class = new \ReflectionClass(CloudPrntPrinter::class);
        $row = [];

        foreach (self::COLUMNS as $property => [$column]) {
            $value = $class->getProperty($property)->getValue($printer);
            $row[$column] = $value instanceof \DateTimeImmutable ? $value->format(self::DATE_FORMAT) : $value;
        }

        return $row;
    }

    private function query(): Builder
    {
        return $this->connections->connection($this->connection)->table($this->table);
    }
}
