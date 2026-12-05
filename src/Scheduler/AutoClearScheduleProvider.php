<?php declare(strict_types=1);

namespace Danilovl\LogViewerBundle\Scheduler;

use Danilovl\LogViewerBundle\DependencyInjection\Configuration;
use Danilovl\LogViewerBundle\Service\ConfigurationProvider;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\{
    RecurringMessage,
    Schedule,
    ScheduleProviderInterface
};

#[AsSchedule(Configuration::AUTO_CLEAR_SCHEDULE_NAME)]
readonly class AutoClearScheduleProvider implements ScheduleProviderInterface
{
    public function __construct(private ConfigurationProvider $configurationProvider) {}

    public function getSchedule(): Schedule
    {
        $message = new AutoClearLogMessage;
        $cron = $this->configurationProvider->autoClearCron;

        $recurringMessage = $cron !== null
            ? RecurringMessage::cron($cron, $message)
            : RecurringMessage::every($this->configurationProvider->autoClearFrequency, $message);

        $schedule = new Schedule;
        $schedule->add($recurringMessage);

        return $schedule;
    }
}
