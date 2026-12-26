<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\Reminder;

use App\Configuration\SystemConfiguration;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sends one template message, straight to Meta's Cloud API or through ArabyBot.
 */
final class Sender
{
    private const META = 'https://graph.facebook.com/v27.0';
    private const ARABYBOT = 'https://app.arabybot.com/api/v1';
    private const TIMEOUT = 10;

    /** Why the last message did not arrive. It never has the token. */
    private string $reason = '';

    public function __construct(
        private readonly SystemConfiguration $configuration,
        private readonly HttpClientInterface $client,
        #[Autowire('%env(default::WHATSAPP_REMINDERS_TOKEN)%')]
        private readonly ?string $environmentToken = null
    ) {
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * @return string the language of the template, as it is named at Meta
     */
    public function language(): string
    {
        $written = $this->setting('template_language');

        return $written !== '' ? $written : 'en';
    }

    /**
     * @return string what is missing in the settings, or nothing
     */
    public function missing(): string
    {
        return match (true) {
            $this->token() === '' => 'There is no access token in the settings.',
            $this->setting('template') === '' => 'There is no template name in the settings.',
            $this->setting('provider') !== 'arabybot' && $this->setting('phone_number_id') === '' => 'There is no phone number ID in the settings.',
            default => '',
        };
    }

    /**
     * @param array<string> $variables
     */
    public function send(string $phone, array $variables): Outcome
    {
        $this->reason = $this->missing();

        if ($this->reason !== '') {
            return Outcome::Refused;
        }

        // WhatsApp refuses a variable with a line break or a row of spaces, and an empty one.
        $variables = array_map(static function (string $text): string {
            $text = trim((string) preg_replace('/\s+/u', ' ', $text));

            return $text === '' ? '-' : mb_substr($text, 0, 500);
        }, $variables);
        $template = $this->setting('template');
        $language = $this->language();

        if ($this->setting('provider') === 'arabybot') {
            $name = 'ArabyBot';
            $address = self::ARABYBOT . '/messages/template';
            $body = ['to' => $phone, 'template' => $template, 'language' => $language, 'variables' => $variables];
        } else {
            $name = 'Meta';
            $address = self::META . '/' . preg_replace('/\D+/', '', $this->setting('phone_number_id')) . '/messages';
            $body = ['messaging_product' => 'whatsapp', 'to' => $phone, 'type' => 'template', 'template' => [
                'name' => $template,
                'language' => ['code' => $language],
                'components' => [['type' => 'body', 'parameters' => array_map(static fn (string $text): array => ['type' => 'text', 'text' => $text], $variables)]],
            ]];
        }

        // Another address is only for tests.
        $test = getenv('WHATSAPP_REMINDERS_API');

        if (\is_string($test) && $test !== '') {
            $address = str_replace([self::META, self::ARABYBOT], rtrim($test, '/'), $address);
        }

        try {
            $answer = $this->client->request('POST', $address, [
                'auth_bearer' => $this->token(),
                'json' => $body,
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
                'max_redirects' => 0,
            ]);
            $status = $answer->getStatusCode();
            $said = json_decode($answer->getContent(false), true);
        } catch (ExceptionInterface) {
            $this->reason = $name . ' did not answer. The message is not sent again, because it may have arrived.';

            return Outcome::Unknown;
        }

        if ($status === 202) {
            $this->reason = $name . ' does not know whether the message arrived, so it is not sent again.';

            return Outcome::Unknown;
        }

        if ($status >= 200 && $status < 300) {
            return Outcome::Sent;
        }

        $said = \is_array($said) ? $said : [];
        $error = $name === 'Meta' ? (\is_array($said['error'] ?? null) ? ($said['error']['message'] ?? '') : '') : ($said['message_en'] ?? $said['message'] ?? $said['error_code'] ?? '');
        // Meta repeats the token in some errors.
        $error = str_replace($this->token(), '…', \is_string($error) ? $error : '');
        $this->reason = trim(\sprintf('%s answered HTTP %d. %s', $name, $status, mb_substr((string) preg_replace('/\s+/u', ' ', $error), 0, 300)));

        return Outcome::Refused;
    }

    private function token(): string
    {
        $kept = trim($this->environmentToken ?? '');

        return $kept !== '' ? $kept : $this->setting('token');
    }

    private function setting(string $name): string
    {
        return trim((string) $this->configuration->find('whatsapp_reminders.' . $name));
    }
}
