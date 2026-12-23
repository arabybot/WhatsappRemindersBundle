<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\EventSubscriber;

use App\Event\SystemConfigurationEvent;
use App\Form\Model\Configuration;
use App\Form\Model\SystemConfiguration;
use App\Form\Type\WeekDaysType;
use KimaiPlugin\WhatsappRemindersBundle\Form\SecretType;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;

final class SettingsSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [SystemConfigurationEvent::class => ['onSettings', 100]];
    }

    public function onSettings(SystemConfigurationEvent $event): void
    {
        $section = (new SystemConfiguration('whatsapp_reminders'))
            ->setTranslation('whatsapp_reminders.title')
            ->setTranslationDomain('messages')
            ->setConfiguration([
                self::field('provider', ChoiceType::class, options: [
                    'choices' => ['Meta (WhatsApp Cloud API)' => 'meta', 'ArabyBot' => 'arabybot'],
                    'choice_translation_domain' => false,
                    'search' => false,
                ])->setRequired(true),
                self::field('token', SecretType::class),
                self::field('phone_number_id', TextType::class, new Regex('/^\s*\d*\s*$/')),
                self::field('template', TextType::class, new Regex('/^\s*[a-z0-9_]*\s*$/')),
                self::field('template_language', TextType::class, new Regex('/^\s*([a-z]{2,3}(_[A-Za-z]{2,4})?)?\s*$/')),
                self::field('timer_hours', IntegerType::class, new Range(min: 1, max: 240)),
                self::field('day_hour', IntegerType::class, new Range(min: 7, max: 21)),
                self::field('weekdays', WeekDaysType::class),
            ]);

        $event->addConfiguration($section);
    }

    /**
     * @param class-string $type
     * @param array<string, mixed> $options
     */
    private static function field(string $name, string $type, ?Constraint $rule = null, array $options = []): Configuration
    {
        return (new Configuration('whatsapp_reminders.' . $name))
            ->setLabel('whatsapp_reminders.' . $name)
            ->setTranslationDomain('messages')
            ->setType($type)
            ->setRequired(false)
            ->setConstraints($rule === null ? [] : [$rule])
            ->setOptions($options + ['help' => 'whatsapp_reminders.' . $name . '_help']);
    }
}
