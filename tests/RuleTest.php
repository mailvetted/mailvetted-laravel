<?php

declare(strict_types=1);

namespace Mailvetted\Laravel\Tests;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Mailvetted\Exception\ConnectionException;
use Mailvetted\Laravel\Facades\Mailvetted as MailvettedFacade;
use Mailvetted\Laravel\MailvettedServiceProvider;
use Mailvetted\Laravel\Rules\Deliverable;
use Mailvetted\Mailvetted;
use Orchestra\Testbench\TestCase;

final class RuleTest extends TestCase
{
    /** @var list<string> */
    private array $calls = [];
    /** @var array<string, array|\Throwable> */
    private array $answers = [];

    protected function getPackageProviders($app): array
    {
        return [MailvettedServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('mailvetted.key', 'ev_test_x');
        $app['config']->set('cache.default', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->singleton(Mailvetted::class, fn () => new Mailvetted('ev_test_x', [
            'transport' => function (string $method, string $url) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
                $email = $q['email'] ?? '';
                $this->calls[] = $email;
                $a = $this->answers[$email] ?? ['email' => $email, 'state' => 'deliverable'];
                if ($a instanceof \Throwable) {
                    throw $a;
                }
                if (isset($a['_status'])) {
                    return [$a['_status'], [], json_encode(['error' => ['code' => 'x', 'message' => 'x']])];
                }
                return [200, [], json_encode($a)];
            },
            'max_retries' => 0,
        ]));
    }

    private function passes(string $email, $rule = 'mailvetted'): bool
    {
        return Validator::make(['email' => $email], ['email' => $rule])->passes();
    }

    public function test_deliverable_passes_and_undeliverable_fails(): void
    {
        $this->answers['bad@x.co'] = ['email' => 'bad@x.co', 'state' => 'undeliverable', 'reason' => 'mailbox_not_found'];
        $this->assertTrue($this->passes('ok@x.co'));
        $v = Validator::make(['email' => 'bad@x.co'], ['email' => 'mailvetted']);
        $this->assertTrue($v->fails());
        $this->assertSame('The email address does not exist. Please check it.', $v->errors()->first('email'));
    }

    public function test_typo_suggestion_message(): void
    {
        $this->answers['jane@gmial.com'] = ['email' => 'jane@gmial.com', 'state' => 'undeliverable', 'did_you_mean' => 'jane@gmail.com'];
        $v = Validator::make(['email' => 'jane@gmial.com'], ['email' => ['required', new Deliverable()]]);
        $this->assertSame('Did you mean jane@gmail.com?', $v->errors()->first('email'));
    }

    public function test_disposable_rejected_by_default_role_only_when_asked(): void
    {
        // Real API shape: both come back as "undeliverable" with their own reason.
        $this->answers['a@mailinator.com'] = ['email' => 'a@mailinator.com', 'state' => 'undeliverable', 'category' => 'invalid', 'reason' => 'disposable', 'disposable' => true];
        $this->answers['info@x.co'] = ['email' => 'info@x.co', 'state' => 'undeliverable', 'category' => 'do_not_mail', 'reason' => 'role_based', 'role' => true];
        $this->answers['trap@x.co'] = ['email' => 'trap@x.co', 'state' => 'undeliverable', 'category' => 'spam_trap', 'reason' => 'spam_trap'];
        $this->assertFalse($this->passes('a@mailinator.com'));
        $this->assertTrue($this->passes('a@mailinator.com', 'mailvetted:!disposable'));
        $this->assertTrue($this->passes('info@x.co'));
        $this->assertFalse($this->passes('info@x.co', 'mailvetted:role'));
        $this->assertFalse($this->passes('info@x.co', ['email', new Deliverable(role: true)]));
        $v = Validator::make(['email' => 'trap@x.co'], ['email' => 'mailvetted']);
        $this->assertSame('The email address cannot be used here. Please use another one.', $v->errors()->first('email'));
    }

    public function test_catch_all_and_strict(): void
    {
        $this->answers['c@x.co'] = ['email' => 'c@x.co', 'state' => 'risky', 'category' => 'catch_all', 'accept_all' => true];
        $this->assertTrue($this->passes('c@x.co'));
        $this->assertFalse($this->passes('c@x.co', 'mailvetted:catch_all'));
        $this->assertFalse($this->passes('c@x.co', 'mailvetted:strict'));
    }

    public function test_fails_open_when_api_is_unavailable(): void
    {
        $this->answers['t@x.co'] = new ConnectionException('timeout');
        $this->answers['n@x.co'] = ['_status' => 402];
        $this->assertTrue($this->passes('t@x.co'));
        $this->assertTrue($this->passes('n@x.co'));
        config(['mailvetted.fail_open' => false, 'mailvetted.reject.unknown' => true]);
        $this->assertFalse($this->passes('t@x.co'));
    }

    public function test_invalid_format_from_api_is_rejected(): void
    {
        $this->answers['nope'] = ['_status' => 422];
        $this->assertFalse($this->passes('nope'));
    }

    public function test_result_is_cached_unknown_is_not(): void
    {
        $this->answers['u@x.co'] = ['email' => 'u@x.co', 'state' => 'unknown'];
        $this->passes('ok@x.co');
        $this->passes('OK@x.co');
        $this->passes('u@x.co');
        $this->passes('u@x.co');
        $this->assertSame(['ok@x.co', 'u@x.co', 'u@x.co'], $this->calls);
    }

    public function test_empty_value_left_to_required_and_turkish_messages(): void
    {
        $this->assertTrue($this->passes('', 'nullable|mailvetted'));
        $this->assertSame([], $this->calls);
        $this->app->setLocale('tr');
        $this->answers['x@y.co'] = ['email' => 'x@y.co', 'state' => 'risky', 'disposable' => true];
        $v = Validator::make(['email' => 'x@y.co'], ['email' => 'mailvetted']);
        $this->assertSame('Lütfen geçici değil, kalıcı bir email adresi kullanın.', $v->errors()->first('email'));
    }

    public function test_facade_gives_the_client(): void
    {
        $this->assertSame('deliverable', MailvettedFacade::verify('a@b.co')['state']);
    }
}
