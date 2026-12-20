<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel;

use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Sends CloudPRNT events to Laravel, whose own dispatcher does not implement PSR-14.
 *
 * @internal
 */
final readonly class LaravelEventDispatcher implements EventDispatcherInterface
{
    public function dispatch(object $event): object
    {
        // Looked up for every event, so Event::fake() always works.
        event($event);

        return $event;
    }
}
