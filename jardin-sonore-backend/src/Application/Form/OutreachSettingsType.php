<?php

declare(strict_types=1);

namespace App\Application\Form;

use App\Application\Form\Model\OutreachSettingsFormModel;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;

/** @extends AbstractType<OutreachSettingsFormModel> */
final class OutreachSettingsType extends AbstractType
{
    /** @param FormBuilderInterface<OutreachSettingsFormModel|null> $builder
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('save', SubmitType::class, [
            'label' => 'mailing.outreach.save_settings',
            'attr' => ['class' => 'internal-button internal-button--secondary'],
        ]);
    }

    public function getParent(): string
    {
        return OutreachSettingsFormModel::class;
    }
}
