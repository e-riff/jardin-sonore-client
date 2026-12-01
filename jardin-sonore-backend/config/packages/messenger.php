<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Application\Mailing\Message\SendMailingCampaignRecipientMessage;
use App\Application\Mailing\Message\SendMailingCampaignTestMessage;
use App\Application\Session\Message\GenerateSessionDocumentMessage;
use App\Application\Session\Message\SendSessionNotificationMessage;

return App::config([
    'framework' => [
        'messenger' => [
            'failure_transport' => 'failed',
            'transports' => [
                'async' => '%env(MESSENGER_TRANSPORT_DSN)%',
                'emails' => [
                    'dsn' => 'doctrine://default?queue_name=emails&auto_setup=0',
                    'retry_strategy' => [
                        'max_retries' => 3,
                        'delay' => 1000,
                        'multiplier' => 2,
                        'max_delay' => 0,
                        'jitter' => 0.1,
                    ],
                    'cooldown_strategy' => [
                        'failure_threshold' => 5,
                        'delay' => 1000,
                        'multiplier' => 2,
                        'max_delay' => 60000,
                        'jitter' => 0,
                    ],
                ],
                'failed' => 'doctrine://default?queue_name=failed',
            ],
            'routing' => [
                SendMailingCampaignTestMessage::class => 'emails',
                SendMailingCampaignRecipientMessage::class => 'emails',
                GenerateSessionDocumentMessage::class => 'async',
                SendSessionNotificationMessage::class => 'emails',
            ],
        ],
    ],
    'when@test' => [
        'framework' => [
            'messenger' => [
                'transports' => [
                    'async' => 'in-memory://',
                    'emails' => 'in-memory://',
                    'failed' => 'in-memory://',
                ],
            ],
        ],
    ],
]);
