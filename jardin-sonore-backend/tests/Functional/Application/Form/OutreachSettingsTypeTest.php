<?php

declare(strict_types=1);

namespace App\Tests\Functional\Application\Form;

use App\Application\Form\Model\OutreachSettingsFormModel;
use App\Application\Form\OutreachSettingsType;
use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormFactoryInterface;

final class OutreachSettingsTypeTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    public function testZeroDisablesWindowAndNegativeValueIsAFieldError(): void
    {
        self::bootKernel(['environment' => 'test']);
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        foreach ([0 => true, 9 => true, -1 => false, 521 => false] as $value => $valid) {
            $model = new OutreachSettingsFormModel(6);
            $form = $factory->create(OutreachSettingsType::class, $model, ['csrf_protection' => false]);
            $form->submit(['weeks' => (string) $value]);
            self::assertSame($valid, $form->isValid());
            if ($valid) {
                self::assertSame($value, $model->weeks);
            } else {
                self::assertNotEmpty(iterator_to_array($form->get('weeks')->getErrors(true)));
            }
        }
    }

    public function testDtoDeclaresTheIntegerFieldAndItsTranslatedOptions(): void
    {
        self::bootKernel(['environment' => 'test']);
        $formFactory = self::getContainer()->get(FormFactoryInterface::class);
        $form = $formFactory->create(OutreachSettingsFormModel::class, new OutreachSettingsFormModel(), ['csrf_protection' => false]);
        self::assertInstanceOf(IntegerType::class, $form->get('weeks')->getConfig()->getType()->getInnerType());
        self::assertSame('mailing', $form->getConfig()->getOption('translation_domain'));
        self::assertSame('mailing.outreach.window_label', $form->get('weeks')->getConfig()->getOption('label'));
        self::assertSame('mailing.outreach.window_help', $form->get('weeks')->getConfig()->getOption('help'));
        self::assertSame(['min' => 0, 'max' => 520], $form->get('weeks')->getConfig()->getOption('attr'));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function submittedWeeks(): iterable
    {
        yield 'disabled' => ['0', true];
        yield 'maximum' => ['520', true];
        yield 'negative' => ['-1', false];
        yield 'too large' => ['521', false];
        yield 'empty uses the integer empty value' => ['', true];
        yield 'not numeric' => ['nope', false];
        yield 'fractional' => ['1.5', false];
    }

    #[DataProvider('submittedWeeks')]
    public function testDtoAndCompatibilityFormHaveTheSameValidation(string $submittedWeeks, bool $valid): void
    {
        self::bootKernel(['environment' => 'test']);
        $formFactory = self::getContainer()->get(FormFactoryInterface::class);
        foreach ([OutreachSettingsFormModel::class, OutreachSettingsType::class] as $formType) {
            $formModel = new OutreachSettingsFormModel();
            $form = $formFactory->create($formType, $formModel, ['csrf_protection' => false]);
            $form->submit(['weeks' => $submittedWeeks]);
            self::assertSame($valid, $form->isValid());
            if ($valid) {
                self::assertSame((int) $submittedWeeks, $formModel->weeks);
            } else {
                self::assertNotEmpty(iterator_to_array($form->get('weeks')->getErrors(true)));
            }
        }
    }

    public function testCompatibilityFormPreservesHtmlNamesAndCsrf(): void
    {
        self::bootKernel(['environment' => 'test']);
        $form = self::getContainer()->get(FormFactoryInterface::class)->create(OutreachSettingsType::class, new OutreachSettingsFormModel());
        $view = $form->createView();
        self::assertSame('outreach_settings', $view->vars['name']);
        self::assertSame('outreach_settings[weeks]', $view['weeks']->vars['full_name']);
        self::assertTrue($view['weeks']->vars['required']);
        self::assertSame('outreach_settings_save', $view['save']->vars['id']);
        self::assertSame(6, $form->getData()->weeks);
        self::assertTrue($form->getConfig()->getOption('csrf_protection'));
    }
}
