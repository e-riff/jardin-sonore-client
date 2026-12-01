<?php

declare(strict_types=1);

namespace App\Application\Form\Model;

use Symfony\Component\Form\Attribute\AsFormType;
use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Validator\Constraints as Assert;

#[AsFormType(options: ['translation_domain' => 'mailing'])]
final class OutreachSettingsFormModel
{
    public function __construct(
        #[FormField(options: [
            'required' => true,
            'label' => 'mailing.outreach.window_label',
            'help' => 'mailing.outreach.window_help',
            'attr' => ['min' => 0, 'max' => 520],
        ])]
        #[Assert\Range(min: 0, max: 520)]
        public int $weeks = 6,
    ) {
    }
}
