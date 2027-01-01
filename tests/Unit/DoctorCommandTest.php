<?php

namespace Ashraful19\LaravelMailbridge\Tests\Unit;

use Ashraful19\LaravelMailbridge\Tests\TestCase;

final class DoctorCommandTest extends TestCase
{
    public function test_doctor_flags_missing_sendgrid_marketing_sender_id(): void
    {
        config()->set('mailbridge.providers', [
            'sendgrid' => [
                'api_key' => 'key',
                'marketing_sender_id' => null,
            ],
        ]);
        config()->set('mailbridge.default.transactional', 'sendgrid');
        config()->set('mailbridge.default.marketing', 'sendgrid');

        $this->artisan('mailbridge:doctor')
            ->assertExitCode(1);
    }

    public function test_doctor_flags_missing_ses_runtime_keys(): void
    {
        config()->set('mailbridge.providers', [
            'ses' => [
                'key' => null,
                'secret' => null,
                'region' => null,
            ],
        ]);
        config()->set('mailbridge.default.transactional', 'ses');
        config()->set('mailbridge.default.marketing', 'ses');

        $this->artisan('mailbridge:doctor')
            ->assertExitCode(1);
    }

    public function test_doctor_flags_missing_mailjet_secret_key(): void
    {
        config()->set('mailbridge.providers', [
            'mailjet' => [
                'api_key' => 'key',
                'secret_key' => null,
            ],
        ]);
        config()->set('mailbridge.default.transactional', 'mailjet');
        config()->set('mailbridge.default.marketing', 'mailjet');

        $this->artisan('mailbridge:doctor')
            ->assertExitCode(1);
    }

    public function test_doctor_passes_when_the_providers_in_use_are_ready(): void
    {
        config()->set('mailbridge.providers', [
            'mailersend' => ['api_key' => 'key'],
            'mailerlite' => ['api_key' => 'key'],
        ]);
        config()->set('mailbridge.default.transactional', 'mailersend');
        config()->set('mailbridge.default.marketing', 'mailerlite');

        $this->artisan('mailbridge:doctor')
            ->doesntExpectOutputToContain('sendgrid')
            ->assertExitCode(0);
    }

    public function test_doctor_checks_fallback_providers(): void
    {
        config()->set('mailbridge.providers', [
            'mailersend' => ['api_key' => 'key'],
            'resend' => ['api_key' => null],
        ]);
        config()->set('mailbridge.default.transactional', 'mailersend');
        config()->set('mailbridge.default.marketing', 'array');
        config()->set('mailbridge.fallbacks.transactional', ['resend']);

        $this->artisan('mailbridge:doctor')
            ->expectsOutputToContain('resend: missing api_key')
            ->assertExitCode(1);
    }
}
