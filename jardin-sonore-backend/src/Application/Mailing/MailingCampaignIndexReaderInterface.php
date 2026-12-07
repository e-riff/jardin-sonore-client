<?php

declare(strict_types=1);

namespace App\Application\Mailing;

interface MailingCampaignIndexReaderInterface
{
    /** @return list<MailingCampaignSummary> */
    public function findAll(): array;
}
