<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class BrevoTransportTest extends TestCase
{
    public function test_brevo_mailer_sends_expected_http_api_payload(): void
    {
        Config::set('services.brevo.key', 'xkeysib-test-secret');
        Config::set('mail.from', [
            'address' => 'sender@example.com',
            'name' => 'CoHub App',
        ]);

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<msg-123>'], 201),
        ]);

        Mail::mailer('brevo')->html('<p>Reset password link</p>', function ($message) {
            $message->to('recipient@example.com', 'Rizka')
                ->subject('Reset Kata Sandi');
        });

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.brevo.com/v3/smtp/email'
                && $request->hasHeader('api-key', 'xkeysib-test-secret')
                && $request['sender'] === ['email' => 'sender@example.com', 'name' => 'CoHub App']
                && $request['to'] === [['email' => 'recipient@example.com', 'name' => 'Rizka']]
                && $request['subject'] === 'Reset Kata Sandi'
                && $request['htmlContent'] === '<p>Reset password link</p>';
        });
    }

    public function test_brevo_mailer_throws_when_api_key_is_missing(): void
    {
        Config::set('services.brevo.key', '');

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Brevo API key is not configured');

        Mail::mailer('brevo')->raw('Test body', function ($message) {
            $message->to('recipient@example.com')->subject('Test');
        });
    }

    public function test_brevo_mailer_throws_when_api_returns_error(): void
    {
        Config::set('services.brevo.key', 'xkeysib-invalid');

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['message' => 'Unauthorized'], 401),
        ]);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Brevo API rejected email (401): Unauthorized');

        Mail::mailer('brevo')->raw('Test body', function ($message) {
            $message->to('recipient@example.com')->subject('Test');
        });
    }
}
