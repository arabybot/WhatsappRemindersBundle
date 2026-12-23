<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\Reminder;

use App\Configuration\SystemConfiguration;
use App\Entity\Timesheet;
use App\Entity\User;
use App\Repository\TimesheetRepository;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Finds who has to be reminded of what, and reminds them. Only people who wrote their number and asked for it.
 */
final class Reminders
{
    public const NUMBER = 'whatsapp_number';
    public const TIMER = 'whatsapp_timer';
    public const DAY = 'whatsapp_day';
    /** No message arrives at night, in the time of the person who gets it. What came up in the night waits for the morning. */
    private const MORNING = 7;
    private const NIGHT = 22;

    public function __construct(
        private readonly UserRepository $users,
        private readonly TimesheetRepository $timesheets,
        private readonly SystemConfiguration $configuration,
        private readonly WorkDays $workDays,
        private readonly Sender $sender,
        private readonly Memory $memory,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return array{sent: int, failed: int}|null null when another run is still at work
     */
    public function run(): ?array
    {
        if (!$this->memory->open()) {
            return null;
        }

        $count = ['sent' => 0, 'failed' => 0];

        try {
            foreach ($this->users->findBy(['enabled' => true, 'systemAccount' => false]) as $user) {
                foreach ($this->of($user) as $key => $text) {
                    $count[$this->tell($user, $key, $text) ? 'sent' : 'failed']++;
                }
            }
        } finally {
            $this->memory->close();
        }

        return $count;
    }

    /**
     * @return string nothing when the message was accepted, or the reason it was not
     */
    public function test(User $user): string
    {
        $number = Number::read((string) $user->getPreferenceValue(self::NUMBER, '', false));

        if ($number === null) {
            return 'This user has no WhatsApp number in the preferences.';
        }

        return $this->sender->send($number, [$user->getDisplayName(), $this->text('test')]) === Outcome::Sent ? '' : $this->sender->reason();
    }

    /**
     * @return iterable<string, string> what is new for one person: a key to remember it by, and the text
     */
    private function of(User $user): iterable
    {
        $timer = (bool) $user->getPreferenceValue(self::TIMER, false, false);
        $day = (bool) $user->getPreferenceValue(self::DAY, false, false);

        if ((!$timer && !$day) || Number::read((string) $user->getPreferenceValue(self::NUMBER, '', false)) === null) {
            return;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone($user->getTimezone()));
        $hour = (int) $now->format('G');

        if ($hour < self::MORNING || $hour >= self::NIGHT) {
            return;
        }

        if ($timer) {
            $limit = max(1, (int) $this->configuration->find('whatsapp_reminders.timer_hours')) * 3600;

            foreach ($this->timesheets->getActiveEntries($user) as $entry) {
                $key = 'timer ' . $entry->getId();
                $seconds = $now->getTimestamp() - ($entry->getBegin()?->getTimestamp() ?? $now->getTimestamp());

                if ($seconds >= $limit && !$this->memory->isDone($key)) {
                    yield $key => $this->text('timer', [
                        '%duration%' => \sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60)),
                        '%work%' => self::work($entry),
                    ]);
                }
            }
        }

        if ($day && $hour >= (int) $this->configuration->find('whatsapp_reminders.day_hour')) {
            $today = 'day ' . $user->getId() . ' ' . $now->format('Y-m-d');

            if (!$this->memory->isDone($today)) {
                $missing = $this->workDays->missing($user, $now);

                if ($missing !== null) {
                    yield $today => $this->text('day', ['%date%' => $missing->format('Y-m-d')]);
                } else {
                    // Asked once a day, not in every run.
                    $this->memory->note($today, Outcome::Sent);
                }
            }
        }
    }

    private function tell(User $user, string $key, string $text): bool
    {
        $number = (string) Number::read((string) $user->getPreferenceValue(self::NUMBER, '', false));
        $outcome = $this->sender->send($number, [$user->getDisplayName(), $text]);
        $this->memory->note($key, $outcome);

        if ($outcome !== Outcome::Sent) {
            // Kimai writes nothing below an error in its log.
            $this->logger->error('WhatsApp reminder to {number}: {reason}', ['number' => Number::hidden($number), 'reason' => $this->sender->reason()]);
        }

        return $outcome === Outcome::Sent;
    }

    private static function work(Timesheet $entry): string
    {
        return implode(' / ', array_filter([
            $entry->getProject()?->getCustomer()?->getName(),
            $entry->getProject()?->getName(),
            $entry->getActivity()?->getName(),
        ], static fn (?string $name): bool => $name !== null && $name !== ''));
    }

    /**
     * In the language of the template, because the rest of the message is in it.
     *
     * @param array<string, string> $values
     */
    private function text(string $name, array $values = []): string
    {
        return $this->translator->trans('whatsapp_reminders.message.' . $name, $values, 'messages', substr($this->sender->language(), 0, 2));
    }
}
