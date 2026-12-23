<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\Reminder;

enum Outcome
{
    case Sent;
    /** It did not leave, so it may be tried again. */
    case Refused;
    /** The connection broke after the message was handed over. Trying again could send it twice. */
    case Unknown;
}
