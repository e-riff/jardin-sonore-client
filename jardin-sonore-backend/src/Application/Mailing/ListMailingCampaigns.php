<?php

declare(strict_types=1);

namespace App\Application\Mailing;

final readonly class ListMailingCampaigns
{
    public function __construct(private MailingCampaignIndexReaderInterface $indexReader)
    {
    }

    /**
     * @return list<MailingCampaignSummary>
     */
    public function __invoke(): array
    {
        return $this->indexReader->findAll();
    }
}
