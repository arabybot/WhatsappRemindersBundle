<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

/**
 * A secret that is never written back into the page. Saved empty, the one that is kept stays.
 *
 * @extends AbstractType<string>
 */
final class SecretType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            if (\in_array($event->getData(), [null, ''], true)) {
                $event->setData($event->getForm()->getData());
            }
        });
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $kept = $form->getData();
        $view->vars['value'] = '';
        $view->vars['attr'] = [
            'autocomplete' => 'new-password',
            'placeholder' => \is_string($kept) && $kept !== '' ? '••••••••' : '',
        ] + $view->vars['attr'];
    }

    public function getParent(): string
    {
        return PasswordType::class;
    }
}
