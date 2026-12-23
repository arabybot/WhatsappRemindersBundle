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
use App\WorkingTime\Mode\WorkingTimeModeNone;
use App\WorkingTime\WorkingTimeService;

/**
 * Which days a person works, and whether a day has any time. A person's contract in Kimai decides, with the holidays that
 * other plugins add to it; without a contract, the weekdays in the settings do.
 */
final class WorkDays
{
    /** A longer absence has no missing day behind it. */
    private const BACK = 7;

    public function __construct(
        private readonly WorkingTimeService $workingTime,
        private readonly TimesheetRepository $timesheets,
        private readonly SystemConfiguration $configuration
    ) {
    }

    /**
     * On a working day: the last working day before it, when nothing was recorded on it.
     */
    public function missing(User $user, \DateTimeImmutable $today): ?\DateTimeImmutable
    {
        if (!$this->isExpected($user, $today)) {
            return null;
        }

        for ($back = 1; $back <= self::BACK; $back++) {
            $day = $today->modify("-$back days");

            if ($this->isExpected($user, $day)) {
                return $this->hasTime($user, $day) ? null : $day;
            }
        }

        return null;
    }

    private function hasContract(User $user): bool
    {
        return $this->workingTime->getContractMode($user)->getId() !== WorkingTimeModeNone::ID;
    }

    private function isExpected(User $user, \DateTimeImmutable $day): bool
    {
        if (!$this->hasContract($user)) {
            $weekdays = explode(',', (string) $this->configuration->find('whatsapp_reminders.weekdays'));

            return \in_array(strtolower($day->format('l')), $weekdays, true);
        }

        // The whole year is asked for, because that is what makes other plugins add holidays and absences.
        $known = $this->workingTime->getYear($user, $day, $day)->getMonth($day)->getDay($day);

        return ($known->getWorkingTime()?->getExpectedTime() ?? 0) > 0 && !$known->hasAddons();
    }

    private function hasTime(User $user, \DateTimeImmutable $day): bool
    {
        if ($this->timesheets->getDurationForTimeRange($day->setTime(0, 0), $day->setTime(23, 59, 59), $user) > 0) {
            return true;
        }

        // A timer that is still running has no duration yet.
        return array_filter(
            $this->timesheets->getActiveEntries($user),
            static fn (Timesheet $entry): bool => $entry->getBegin()?->format('Y-m-d') === $day->format('Y-m-d')
        ) !== [];
    }
}
