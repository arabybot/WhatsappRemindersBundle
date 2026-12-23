<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\DependencyInjection;

use App\Plugin\AbstractPluginExtension;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader;

final class WhatsappRemindersExtension extends AbstractPluginExtension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        // The settings as they are before anyone changes them. An empty text means that there is no value.
        $this->registerBundleConfiguration($container, [
            'provider' => 'meta',
            'token' => '',
            'phone_number_id' => '',
            'template' => 'kimai_reminder',
            'template_language' => 'en',
            'timer_hours' => 10,
            'day_hour' => 9,
            'weekdays' => 'monday,tuesday,wednesday,thursday,friday',
        ]);

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
    }
}
