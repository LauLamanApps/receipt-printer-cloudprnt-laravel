<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Security;

/**
 * The account a printer logged in with, as returned by the authenticator.
 * Inject it into your own queue or an event listener to tell accounts apart.
 */
final readonly class CurrentPrinterAccount
{
    /** @internal */
    public const REQUEST_ATTRIBUTE = '_cloudprnt_account';

    /**
     * Null outside a printer's request, e.g. when your application enqueues a
     * job or in a queued listener, and when no login is configured.
     */
    public function get(): ?string
    {
        return request()->attributes->get(self::REQUEST_ATTRIBUTE);
    }
}
