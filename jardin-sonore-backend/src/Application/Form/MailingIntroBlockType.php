<?php

declare(strict_types=1);

namespace App\Application\Form;

use App\Application\Backoffice\TableSort;
use App\Application\Form\Model\MailingIntroBlockFormModel;
use App\Infrastructure\Doctrine\Repository\ArticleDoctrineRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\UX\Dropzone\Form\DropzoneType;

/** @extends AbstractType<MailingIntroBlockFormModel> */
final class MailingIntroBlockType extends AbstractType
{
    public function __construct(private readonly ArticleDoctrineRepository $articleRepository)
    {
    }

    /**
     * @param FormBuilderInterface<MailingIntroBlockFormModel|null> $builder
     * @param array<string, mixed>                                  $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $disabled = true === $options['locked'];
        $articleChoices = [];
        foreach ($this->articleRepository->searchCatalog('', 'published', TableSort::fromQuery('title', 'asc', ['title'], 'title', 'asc')) as $article) {
            $articleChoices["{$article['title']} (#{$article['id']})"] = $article['id'];
        }

        $builder
            ->add('id', HiddenType::class)
            ->add('articleId', ChoiceType::class, [
                'label' => 'mailing.form.article_selection',
                'choices' => $articleChoices,
                'choice_translation_domain' => false,
                'required' => false,
                'disabled' => $disabled,
            ])
            ->add('showCover', CheckboxType::class, ['label' => 'mailing.form.show_cover', 'required' => false, 'disabled' => $disabled])
            ->add('attribution', TextType::class, ['label' => 'mailing.form.attribution', 'required' => false, 'empty_data' => '', 'disabled' => $disabled])
            ->add('ordered', CheckboxType::class, ['label' => 'mailing.form.ordered', 'required' => false, 'disabled' => $disabled])
            ->add('kind', ChoiceType::class, [
                'label' => 'mailing.form.intro_kind',
                'choices' => [
                    'mailing.form.intro_paragraph' => 'paragraph',
                    'mailing.form.intro_image' => 'image',
                    'mailing.form.intro_split' => 'split',
                    'mailing.form.intro_quote' => 'quote',
                    'mailing.form.intro_list' => 'list',
                    'mailing.form.intro_article' => 'article',
                ],
                'disabled' => $disabled,
            ])
            ->add('text', TextareaType::class, [
                'label' => 'mailing.form.intro_text',
                'required' => false,
                'disabled' => $disabled,
                'empty_data' => '',
                'attr' => ['rows' => 5],
            ])
            ->add('imageFile', DropzoneType::class, [
                'label' => 'mailing.form.intro_image_file',
                'required' => false,
                'disabled' => $disabled,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('imageAlt', TextType::class, [
                'label' => 'mailing.form.intro_image_alt',
                'required' => false,
                'disabled' => $disabled,
            ])
            ->add('imageDecorative', CheckboxType::class, [
                'label' => 'mailing.form.intro_image_decorative',
                'required' => false,
                'disabled' => $disabled,
            ])
            ->add('imageSide', ChoiceType::class, [
                'label' => 'mailing.form.intro_image_side',
                'choices' => [
                    'mailing.form.intro_image_left' => 'left',
                    'mailing.form.intro_image_right' => 'right',
                ],
                'disabled' => $disabled,
                'required' => false,
                'empty_data' => 'right',
            ]);

        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $submittedData = $event->getData();
            if (!is_array($submittedData)) {
                return;
            }

            $block = $event->getForm()->getData();
            if (!$block instanceof MailingIntroBlockFormModel) {
                return;
            }

            if (!is_string($submittedData['id'] ?? null) || '' === $submittedData['id']) {
                $submittedData['id'] = $block->id;
            }
            if (!is_string($submittedData['kind'] ?? null) || '' === $submittedData['kind']) {
                $submittedData['kind'] = $block->kind;
            }

            $event->setData($submittedData);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MailingIntroBlockFormModel::class,
            'translation_domain' => 'mailing',
            'locked' => false,
        ]);
    }
}
