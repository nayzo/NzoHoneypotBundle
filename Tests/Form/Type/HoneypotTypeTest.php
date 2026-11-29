<?php

/*
 * This file is part of the NzoHoneypotBundle package.
 *
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Nzo\HoneypotBundle\Tests\Form\Type;

use Nzo\HoneypotBundle\Form\Type\HoneypotType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\Validator\Constraints\Blank;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Validation;

class HoneypotTypeTest extends TestCase
{
    private const DEFAULT_MESSAGE = 'An error has occurred, please refresh the page and try again.';

    private FormFactoryInterface $factory;

    protected function setUp(): void
    {
        $this->factory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }

    /**
     * @dataProvider validSubmissions
     */
    public function testEmptyOrMissingTrapIsValidAndDoesNotEnterTheFormData(array $submission): void
    {
        $form = $this->createContactForm();
        $form->submit($submission + ['name' => 'Ada']);

        $this->assertTrue($form->isValid());
        $this->assertSame(['name' => 'Ada'], $form->getData());
    }

    public static function validSubmissions(): iterable
    {
        yield 'empty' => [['company_website' => '']];
        yield 'null' => [['company_website' => null]];
        yield 'missing' => [[]];
    }

    /**
     * @dataProvider invalidValues
     */
    public function testFilledOrMalformedTrapRendersEmptyAndBubblesAGenericError(string|array $value): void
    {
        $form = $this->createContactForm();
        $form->submit(['name' => 'Ada', 'company_website' => $value]);

        $this->assertFalse($form->isValid());
        $this->assertCount(1, $errors = $form->getErrors());
        $this->assertSame(self::DEFAULT_MESSAGE, $errors[0]->getMessage());
        $this->assertSame($form->get('company_website'), $errors[0]->getOrigin());
        $this->assertSame('', $form->createView()['company_website']->vars['value']);
    }

    public static function invalidValues(): iterable
    {
        yield 'text' => ['example.com'];
        yield 'zero' => ['0'];
        yield 'whitespace' => [" \t\r\n"];
        yield 'array' => [['example.com']];
        yield 'empty array' => [[]];
    }

    public function testAddingAttributesKeepsTheHidingAndAccessibilityDefaults(): void
    {
        $view = $this->createContactForm(['attr' => ['class' => 'offscreen']])->createView()['company_website'];

        $this->assertSame('offscreen', $view->vars['attr']['class']);
        $this->assertSame('off', $view->vars['attr']['autocomplete']);
        $this->assertSame(-1, $view->vars['attr']['tabindex']);
        $this->assertSame('true', $view->vars['attr']['aria-hidden']);
        $this->assertTrue($view->vars['attr']['inert']);
        $this->assertStringContainsString('clip-path: inset(50%)', $view->vars['attr']['style']);
        $this->assertContains('text', $view->vars['block_prefixes']);
        $this->assertContains('nzo_honeypot', $view->vars['block_prefixes']);
        $this->assertFalse($view->vars['required']);
        $this->assertFalse($view->vars['label']);
        $this->assertSame('', $view->vars['value']);
    }

    public function testInlineStyleCanBeDisabledWithoutLosingOtherAttributes(): void
    {
        $view = $this->createContactForm(['attr' => ['style' => false]])->createView()['company_website'];

        $this->assertFalse($view->vars['attr']['style']);
        $this->assertTrue($view->vars['attr']['inert']);
    }

    /**
     * @dataProvider additionalConstraints
     */
    public function testAdditionalConstraintsCannotReplaceTheBlankCheck(Length|array $constraints): void
    {
        $form = $this->createContactForm(['constraints' => $constraints]);
        $form->submit(['name' => 'Ada', 'company_website' => 'abc']);

        $this->assertFalse($form->isValid());
        $this->assertSame(self::DEFAULT_MESSAGE, $form->getErrors()[0]->getMessage());
    }

    public static function additionalConstraints(): iterable
    {
        yield 'empty list' => [[]];
        yield 'single constraint' => [new Length(max: 10)];
        yield 'list of constraints' => [[new Length(max: 10)]];
    }

    public function testAdditionalConstraintsStillRun(): void
    {
        $form = $this->createContactForm(['constraints' => new Length(max: 1, maxMessage: 'Too long.')]);
        $form->submit(['name' => 'Ada', 'company_website' => 'abc']);

        $this->assertCount(2, $errors = $form->getErrors());
        $this->assertSame('Too long.', $errors[1]->getMessage());
    }

    /**
     * @dataProvider invalidValues
     */
    public function testTheMessageCanBeCustomized(string|array $value): void
    {
        $form = $this->createContactForm(['honeypot_message' => 'Please try again later.']);
        $form->submit(['name' => 'Ada', 'company_website' => $value]);

        $this->assertSame('Please try again later.', $form->getErrors()[0]->getMessage());
    }

    public function testHoneypotGroupWorksAlongsideCustomValidationGroups(): void
    {
        $form = $this->createContactForm([], ['validation_groups' => ['contact', HoneypotType::HONEYPOT_GROUP]]);
        $form->submit(['name' => 'Ada', 'company_website' => 'example.com']);

        $this->assertFalse($form->isValid());
        $this->assertSame(Blank::NOT_BLANK_ERROR, $form->getErrors()[0]->getCause()->getCode());
    }

    public function testTheMessageMustBeAString(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->createContactForm(['honeypot_message' => []]);
    }

    public function testCreatingTheTypeWithoutValidationFailsExplicitly(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('HoneypotType requires Symfony form validation.');

        Forms::createFormFactory()->create(HoneypotType::class);
    }

    private function createContactForm(array $fieldOptions = [], array $formOptions = []): FormInterface
    {
        return $this->factory->createBuilder(FormType::class, null, $formOptions)
            ->add('name', TextType::class)
            ->add('company_website', HoneypotType::class, $fieldOptions)
            ->getForm();
    }
}
