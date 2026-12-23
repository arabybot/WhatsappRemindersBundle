<?php

/*
 * This file is part of the "WhatsApp Reminders" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\WhatsappRemindersBundle\Command;

use App\Repository\UserRepository;
use KimaiPlugin\WhatsappRemindersBundle\Reminder\Reminders;
use KimaiPlugin\WhatsappRemindersBundle\Reminder\Sender;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'kimai:whatsapp:remind', description: 'Reminds people on WhatsApp of a timer that runs too long and of a working day without time')]
final class RemindCommand extends Command
{
    public function __construct(private readonly Reminders $reminders, private readonly Sender $sender, private readonly UserRepository $users)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('test', null, InputOption::VALUE_REQUIRED, 'Only send a test message to the user with this name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $missing = $this->sender->missing();

        if ($missing !== '') {
            $io->error($missing . ' See System > Settings > WhatsApp reminders.');

            return Command::FAILURE;
        }

        $name = $input->getOption('test');

        if (\is_string($name)) {
            $user = $this->users->findOneBy(['username' => $name, 'enabled' => true]);
            $reason = $user === null ? 'There is no user with this name.' : $this->reminders->test($user);

            if ($reason !== '') {
                $io->error($reason);

                return Command::FAILURE;
            }

            $io->success('The message was accepted.');

            return Command::SUCCESS;
        }

        $count = $this->reminders->run();

        if ($count === null) {
            $io->writeln('Another run is still at work.');

            return Command::SUCCESS;
        }

        $io->writeln(\sprintf('Sent: %d. Not sent: %d.%s', $count['sent'], $count['failed'], $count['failed'] > 0 ? ' The reason is in Kimai\'s log.' : ''));

        return $count['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
