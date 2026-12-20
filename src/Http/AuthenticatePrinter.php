<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Security\CurrentPrinterAccount;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Security\PrinterAuthenticatorInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Protocol\MacAddress;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Security\BasicAuthenticator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asks the configured authenticator, if any, whether a printer may use the route.
 *
 * @internal
 */
final readonly class AuthenticatePrinter
{
    /**
     * Laravel creates middleware again after the response, so the authenticator
     * is only looked up when it is needed.
     *
     * @param \Closure(): ?PrinterAuthenticatorInterface $authenticator
     */
    public function __construct(
        private \Closure $authenticator,
    ) {
    }

    /** @param \Closure(Request): Response $next */
    public function handle(Request $request, \Closure $next): Response
    {
        $authenticator = ($this->authenticator)();
        if ($authenticator !== null) {
            $account = $authenticator->authenticate(
                MacAddress::normalize($this->printerMac($request)),
                $request->getUser(),
                $request->getPassword()
            );
            if ($account === null) {
                return new JsonResponse(
                    ['error' => 'Invalid CloudPRNT user name or password'],
                    401,
                    ['WWW-Authenticate' => BasicAuthenticator::CHALLENGE]
                );
            }
            $request->attributes->set(CurrentPrinterAccount::REQUEST_ATTRIBUTE, $account);
        }

        return $next($request);
    }

    /** The address that the controller will use: from the body of a poll, else from the query. */
    private function printerMac(Request $request): string
    {
        if ($request->isMethod('POST')) {
            $data = json_decode($request->getContent(), true);
            $mac = \is_array($data) ? $data['printerMAC'] ?? null : null;
        } else {
            $mac = $request->query('mac');
        }

        return \is_string($mac) ? $mac : '';
    }
}
