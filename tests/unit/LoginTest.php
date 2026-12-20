<?php

declare(strict_types=1);

namespace Tests\Unit\LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel;

use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Security\CurrentPrinterAccount;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Laravel\Security\PrinterAuthenticatorInterface;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJob;
use LauLamanApps\ReceiptPrinter\CloudPrnt\Queue\PrintJobQueueInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class LoginPerCustomer implements PrinterAuthenticatorInterface
{
    public function authenticate(string $printerMac, ?string $username, ?string $password): ?string
    {
        return $printerMac === '00:11:62:aa:bb:cc' && [$username, $password] === ['front', 'desk'] ? 'customer-1' : null;
    }
}

/** Only looks for jobs, and remembers for which account. */
final class AccountRecordingQueue implements PrintJobQueueInterface
{
    /** @var list<?string> */
    public array $accounts = [];

    public function __construct(private readonly CurrentPrinterAccount $account)
    {
    }

    public function peek(string $printerMac): ?PrintJob
    {
        $this->accounts[] = $this->account->get();

        return null;
    }

    public function enqueue(PrintJob $job): void
    {
        throw new \LogicException('Not used.');
    }

    public function find(string $printerMac, string $token): ?PrintJob
    {
        throw new \LogicException('Not used.');
    }

    public function markDownloaded(string $printerMac, string $token): ?PrintJob
    {
        throw new \LogicException('Not used.');
    }

    public function complete(string $printerMac, string $token, bool $success, string $resultCode): ?PrintJob
    {
        throw new \LogicException('Not used.');
    }

    public function remove(string $printerMac, string $token): ?PrintJob
    {
        throw new \LogicException('Not used.');
    }
}

final class LoginTest extends TestCase
{
    #[Test]
    public function itRequiresTheLoginOnEveryRequest(): void
    {
        $this->assertSame([200, 404, 200], $this->statusCodes());

        $this->withBasicAuth('printer', 'wrong');
        $this->assertSame([401, 401, 401], $this->statusCodes());

        $this->withoutHeader('Authorization');
        $this->assertSame([401, 401, 401], $this->statusCodes());
        $this->assertStringStartsWith('Basic realm=', (string) $this->poll()->headers->get('WWW-Authenticate'));
    }

    /** @param array<string, mixed> $config */
    #[Test]
    #[DataProvider('refusedConfigProvider')]
    public function itRefusesEveryRequestWithoutAValidLoginInTheConfig(array $config): void
    {
        $this->configure($config);

        $this->assertSame([500, 500, 500], $this->statusCodes());
    }

    public static function refusedConfigProvider(): iterable
    {
        yield 'nothing, such as a missing environment variable' => [['username' => null, 'password' => null]];
        yield 'empty environment variables' => [['username' => '', 'password' => '']];
        yield 'only a user name' => [['password' => null]];
        yield 'only a user name, without login allowed' => [['password' => null, 'allow_without_login' => true]];
        yield 'both ways' => [['authenticator' => LoginPerCustomer::class]];
        yield 'another class' => [['username' => null, 'password' => null, 'authenticator' => \stdClass::class]];
    }

    #[Test]
    public function itWorksWithoutALoginWhenThatIsAllowed(): void
    {
        $this->withoutHeader('Authorization');
        $this->configure(['username' => null, 'password' => null, 'allow_without_login' => true]);

        $this->assertSame([200, 404, 200], $this->statusCodes());
    }

    #[Test]
    public function itAsksYourOwnAuthenticator(): void
    {
        $this->configure(['username' => null, 'password' => null, 'authenticator' => LoginPerCustomer::class]);
        $this->assertSame([401, 401, 401], $this->statusCodes());

        $this->withBasicAuth('front', 'desk');
        $this->assertSame([200, 404, 200], $this->statusCodes());
        $this->assertSame([200, 404, 200], $this->statusCodes('00-11-62-AA-BB-CC'));
        $this->assertSame([401, 401, 401], $this->statusCodes('00:11:62:00:00:01'));
        // A poll must be judged by the address in its body, which is the one that gets used.
        $this->postJson('/cloudprnt?mac=' . self::MAC, ['printerMAC' => '00:11:62:00:00:01'])->assertUnauthorized();
    }

    #[Test]
    public function aQueueKnowsTheAccountThatLoggedIn(): void
    {
        $this->app->instance(AccountRecordingQueue::class, $queue = new AccountRecordingQueue(new CurrentPrinterAccount()));
        $this->configure(['username' => null, 'password' => null, 'authenticator' => LoginPerCustomer::class, 'queue' => AccountRecordingQueue::class]);

        $this->withBasicAuth('front', 'desk')->poll()->assertOk();

        $this->assertSame(['customer-1'], $queue->accounts);
    }

    /** @param array<string, mixed> $config */
    private function configure(array $config): void
    {
        foreach ($config as $key => $value) {
            $this->app['config']->set("receipt-printer-cloudprnt.{$key}", $value);
        }
    }

    /** @return list<int> */
    private function statusCodes(string $mac = self::MAC): array
    {
        return [
            $this->poll(['printerMAC' => $mac])->getStatusCode(),
            $this->download(['mac' => $mac])->getStatusCode(),
            $this->confirm(['mac' => $mac])->getStatusCode(),
        ];
    }
}
