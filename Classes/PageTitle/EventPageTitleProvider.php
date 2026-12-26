<?php
declare(strict_types=1);

namespace nkfire\RescueReports\PageTitle;

use nkfire\RescueReports\Domain\Model\Event;
use TYPO3\CMS\Core\PageTitle\AbstractPageTitleProvider;

final class EventPageTitleProvider extends AbstractPageTitleProvider
{
    public function setEvent(Event $event): void
    {
        $this->title = $event->getTitle();
        if ($event->getStart()) {
            $this->title .= ' – ' . $event->getStart()->format('d.m.Y');
        }
    }
}
