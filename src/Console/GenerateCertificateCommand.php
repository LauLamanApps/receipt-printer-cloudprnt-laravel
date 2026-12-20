<?php

declare(strict_types=1);

namespace LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Console;

use Illuminate\Console\Command;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Security\Certificate;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Security\CertificateGenerator;

final class GenerateCertificateCommand extends Command
{
    protected $signature = 'receipt-printer:cloudprnt:certificate
        {hosts* : Host names and IP addresses in the printer\'s server URL}
        {--dir= : Directory to write the files to, default storage/app/cloudprnt-tls}
        {--days=825 : Days the server certificate is valid}';

    protected $description = 'Create a CA certificate for the printer and an https certificate for the CloudPRNT server';

    public function handle(): int
    {
        /** @var non-empty-list<string> $hosts */
        $hosts = $this->argument('hosts');
        $dir = rtrim($this->option('dir') ?? storage_path('app/cloudprnt-tls'), '/');
        $days = filter_var($this->option('days'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($days === false) {
            $this->components->error('--days must be a number of at least 1.');

            return self::FAILURE;
        }
        $generator = new CertificateGenerator();

        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Could not create directory "%s".', $dir));
        }
        if (!is_file($dir . '/.gitignore')) {
            $this->write($dir . '/.gitignore', "*.key\n*.p12\n");
        }

        // The CA is reused, so a renewed server certificate needs no new upload to the printers.
        $hasCertificate = is_file($dir . '/ca.pem');
        if ($hasCertificate !== is_file($dir . '/ca.key')) {
            $this->components->error(sprintf('"%s" has only one of ca.pem and ca.key. Restore the other, or remove it to start over.', $dir));

            return self::FAILURE;
        }
        $authority = $hasCertificate
            ? new Certificate($this->read($dir . '/ca.pem'), $this->read($dir . '/ca.key'))
            : $generator->createAuthority();
        $server = $generator->createServerCertificate($authority, $hosts, $days);

        if (!$hasCertificate) {
            $this->write($dir . '/ca.key', $authority->privateKey, 0600);
            $this->write($dir . '/ca.pem', $authority->certificate);
        }
        $this->write($dir . '/server.key', $server->privateKey, 0600);
        $this->write($dir . '/server.pem', $server->certificate);

        $this->components->info(sprintf('Certificate for %s, valid until %s.', implode(', ', $hosts), $server->expiresAt()->format('Y-m-d')));
        $this->components->bulletList([
            sprintf('%s/ca.pem: %s', $dir, $hasCertificate
                ? 'unchanged, printers that have it need nothing'
                : 'upload to the printer, CloudPRNT > HTTPS trust level > Use custom CA-Certificate set'),
            sprintf('%s/server.pem and server.key: install in the web server', $dir),
            sprintf('%s/ca.key: keep secret, only needed to renew the server certificate', $dir),
        ]);

        return self::SUCCESS;
    }

    private function read(string $file): string
    {
        $contents = file_get_contents($file);

        return $contents !== false ? $contents : throw new \RuntimeException(sprintf('Could not read "%s".', $file));
    }

    private function write(string $file, #[\SensitiveParameter] string $contents, int $mode = 0644): void
    {
        // Set the mode before there is anything secret to read.
        if (!touch($file) || !chmod($file, $mode) || file_put_contents($file, $contents) === false) {
            throw new \RuntimeException(sprintf('Could not write "%s".', $file));
        }
    }
}
