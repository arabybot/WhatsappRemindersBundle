<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\EventSubscriber;

use App\Entity\UserPreference;
use App\Event\UserPreferenceEvent;
use App\Form\Type\YesNoType;
use KimaiPlugin\WhatsappRemindersBundle\Reminder\Number;
use KimaiPlugin\WhatsappRemindersBundle\Reminder\Reminders;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Each person's own number and choices. Nothing is sent before the person makes them.
 */
final class PreferencesSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [UserPreferenceEvent::class => ['onPreferences', 100]];
    }

    public function onPreferences(UserPreferenceEvent $event): void
    {
        $number = self::preference(Reminders::NUMBER, 'number', '', TextType::class, 1);
        $number->addConstraint(new Callback(static function (mixed $written, ExecutionContextInterface $context): void {
            if (\is_scalar($written) && trim((string) $written) !== '' && Number::read((string) $written) === null) {
                $context->buildViolation('whatsapp_reminders.number_wrong')->setTranslationDomain('messages')->addViolation();
            }
        }));

        // Read from left to right in every language, and with the right keyboard on a phone.
        $number->setOptions($number->getOptions() + ['attr' => ['dir' => 'ltr', 'inputmode' => 'tel', 'autocomplete' => 'tel']]);

        $event->addPreference($number);
        $event->addPreference(self::preference(Reminders::TIMER, 'timer', false, YesNoType::class, 2));
        $event->addPreference(self::preference(Reminders::DAY, 'day', false, YesNoType::class, 3));
    }

    /**
     * @param class-string $type
     */
    private static function preference(string $name, string $text, string|bool $value, string $type, int $order): UserPreference
    {
        return (new UserPreference($name, $value))
            ->setOrder(2000 + $order)
            ->setSection('whatsapp_reminders')
            ->setType($type)
            ->setOptions(['label' => 'whatsapp_reminders.' . $text, 'help' => 'whatsapp_reminders.' . $text . '_help', 'required' => false]);
    }
}
