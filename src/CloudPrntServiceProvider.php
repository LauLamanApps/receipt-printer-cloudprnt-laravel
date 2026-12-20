<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Support\ServiceProvider;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Console\GenerateCertificateCommand;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database\DatabasePrinterRepository;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Database\DatabasePrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Http\AuthenticatePrinter;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Security\PrinterAuthenticatorInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Security\SharedCredentialsAuthenticator;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterRepositoryInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\PrinterTracker;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Printer\ReceiptPrinterFactory;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\EventDispatchingPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\FilesystemPrintJobQueue;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Server\CloudPrntServer;
use LauLamanApps\ReceiptPrinter\StarMicronics\Driver\PrinterDriver;

final class CloudPrntServiceProvider extends ServiceProvider
{
    private const CONFIG = 'receipt-printer-cloudprnt';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/receipt-printer-cloudprnt.php', self::CONFIG);

        $this->app->singleton(PrintJobQueueInterface::class, fn (Application $app): PrintJobQueueInterface => new EventDispatchingPrintJobQueue(
            $this->queue($app),
            new LaravelEventDispatcher(),
        ));

        $this->app->singleton(PrinterRepositoryInterface::class, fn (Application $app): PrinterRepositoryInterface => $this->printers($app));

        $this->app->singleton(CloudPrntServer::class, fn (Application $app): CloudPrntServer => new CloudPrntServer(
            $app->make(PrintJobQueueInterface::class),
            $this->printerStorage() === 'none' ? null : new PrinterTracker(
                $app->make(PrinterRepositoryInterface::class),
                new LaravelEventDispatcher(),
            ),
        ));

        $this->app->singleton(ReceiptPrinterFactory::class, static fn (Application $app): ReceiptPrinterFactory => new ReceiptPrinterFactory(
            $app->make(PrintJobQueueInterface::class),
            // Configured by receipt-printer-laravel, e.g. to allow images from a URL.
            $app->bound(PrinterDriver::class) ? $app->make(PrinterDriver::class) : null,
        ));

        $this->app->bind(AuthenticatePrinter::class, fn (Application $app): AuthenticatePrinter => new AuthenticatePrinter(
            fn (): ?PrinterAuthenticatorInterface => $this->authenticator($app)
        ));
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/../routes/cloudprnt.php');

        if (!$this->app->runningInConsole()) {
            return;
        }

        $this->commands([GenerateCertificateCommand::class]);
        $this->publishes([
            __DIR__ . '/../config/receipt-printer-cloudprnt.php' => config_path('receipt-printer-cloudprnt.php'),
        ], 'receipt-printer-cloudprnt-config');

        // Storage that is not used does not add a table to the application.
        if ($this->config('queue') === 'database') {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations/2026_12_20_000001_create_cloudprnt_print_jobs_table.php');
        }
        if ($this->printerStorage() === 'database') {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations/2026_12_20_000002_create_cloudprnt_printers_table.php');
        }
    }

    private function queue(Application $app): PrintJobQueueInterface
    {
        return match ($queue = $this->config('queue')) {
            'database' => $app->make(DatabasePrintJobQueue::class),
            'filesystem' => new FilesystemPrintJobQueue($this->config('queue_dir') ?? $app->storagePath('app/cloudprnt')),
            default => $this->custom($app, 'queue', $queue, PrintJobQueueInterface::class),
        };
    }

    private function printerStorage(): mixed
    {
        return $this->config('printers') ?? ($this->config('queue') === 'database' ? 'database' : 'none');
    }

    private function printers(Application $app): PrinterRepositoryInterface
    {
        return match ($printers = $this->printerStorage()) {
            'database' => new DatabasePrinterRepository(
                $app->make(ConnectionResolverInterface::class),
                $this->config('connection'),
                $this->config('tables.printer')
            ),
            'none' => throw new \LogicException(sprintf(
                'Printers are not remembered. Set "%s.printers" to "database" or to your own class.',
                self::CONFIG
            )),
            default => $this->custom($app, 'printers', $printers, PrinterRepositoryInterface::class),
        };
    }

    private function authenticator(Application $app): ?PrinterAuthenticatorInterface
    {
        $username = $this->config('username');
        $password = $this->config('password');
        $authenticator = $this->config('authenticator');

        if ($authenticator !== null) {
            if ($username !== null || $password !== null) {
                throw new \LogicException(sprintf('Set either "%1$s.authenticator", or "%1$s.username" and "password".', self::CONFIG));
            }

            return $this->custom($app, 'authenticator', $authenticator, PrinterAuthenticatorInterface::class);
        }

        if ($username !== null && $password !== null) {
            return new SharedCredentialsAuthenticator($username, $password);
        }

        // Laravel gives null for a missing environment variable, which must not open up the route.
        if ($username === null && $password === null && $this->config('allow_without_login') === true) {
            return null;
        }

        throw new \LogicException(sprintf(
            'CloudPRNT has no login. Set CLOUDPRNT_USERNAME and CLOUDPRNT_PASSWORD, or "%1$s.authenticator". '
            . 'If something else protects the route, set "%1$s.allow_without_login" to true.',
            self::CONFIG
        ));
    }

    /**
     * @template T of object
     * @param class-string<T> $interface
     * @return T
     */
    private function custom(Application $app, string $option, mixed $class, string $interface): object
    {
        $service = \is_string($class) && $class !== '' ? $app->make($class) : null;

        return $service instanceof $interface ? $service : throw new \LogicException(sprintf(
            '"%s.%s" must be a class that implements %s, got "%s".',
            self::CONFIG,
            $option,
            $interface,
            get_debug_type($service ?? $class)
        ));
    }

    private function config(string $key): mixed
    {
        return $this->app->make(Repository::class)->get(self::CONFIG . '.' . $key);
    }
}
