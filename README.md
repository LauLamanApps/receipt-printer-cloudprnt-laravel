# Star CloudPRNT for Laravel

Laravel package for [`receipt-printer-cloudprnt`](https://github.com/LauLamanApps/receipt-printer-cloudprnt): printers collect their jobs from your
app. With a route, a login, events, and printers and jobs in your database. For Laravel 11, 12 and 13. Only for Star printers: the printer itself must speak
the protocol.

**[Full documentation](https://laulamanapps.github.io/receipt-printer/)** · [CloudPRNT in Laravel](https://laulamanapps.github.io/receipt-printer/cloudprnt/laravel/) · [Printers and jobs](https://laulamanapps.github.io/receipt-printer/cloudprnt/printers-and-jobs/) · [Events](https://laulamanapps.github.io/receipt-printer/cloudprnt/events/) · [Security](https://laulamanapps.github.io/receipt-printer/cloudprnt/security/)

## Installation

```bash
composer require laulamanapps/receipt-printer-cloudprnt-laravel
php artisan migrate
```

```ini
# .env
CLOUDPRNT_USERNAME=printer
CLOUDPRNT_PASSWORD=
```

The package registers the route. Requests fail until there is a login, because anyone who can reach the URL could
otherwise download print jobs.

In the CloudPRNT settings of the printer, enter the same user name and password, and the server URL
`https://your-app.example/cloudprnt`.

## Quick reference

Print to any printer that has polled. It needs no configuration:

```php
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterRepositoryInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\ReceiptPrinterFactory;

/** @var PrinterRepositoryInterface $printers */
/** @var ReceiptPrinterFactory $receiptPrinters */
$printer = $printers->findByMac('00:11:62:aa:bb:cc'); // null when it has not polled yet
$receiptPrinters->create($printer)->print($receipt);
```

| To | Use |
|---|---|
| Change the configuration | `php artisan vendor:publish --tag=receipt-printer-cloudprnt-config` |
| Print to a named printer | The `cloudprnt` transport of [receipt-printer-laravel](https://github.com/LauLamanApps/receipt-printer-laravel) |
| [Keep jobs somewhere else](https://laulamanapps.github.io/receipt-printer/cloudprnt/laravel/#configuration) | `queue`: `database`, `filesystem` or your own class |
| [Give every printer its own login](https://laulamanapps.github.io/receipt-printer/cloudprnt/security/#a-login-per-printer) | `authenticator`: your `PrinterAuthenticatorInterface` |
| [React to a job or printer](https://laulamanapps.github.io/receipt-printer/cloudprnt/events/) | Events such as `JobPrinted`, `JobFailed` and `PrinterConditionsChanged` |
| Look up jobs | The `CloudPrntJob` model |
| [Delete old jobs](https://laulamanapps.github.io/receipt-printer/cloudprnt/laravel/#clean-up-old-jobs) | `DatabasePrintJobQueue::purgeCompleted()` |
| [Make a certificate](https://laulamanapps.github.io/receipt-printer/cloudprnt/security/#https) | `php artisan receipt-printer:cloudprnt:certificate <host>` |

**A queued listener for a job event must implement `ShouldBeEncrypted`.** The job holds binary data, which Laravel cannot
put in its queue otherwise, and then the request of the printer fails.

## Tests

```bash
composer install
composer test
```

## License

[MIT](LICENSE)
