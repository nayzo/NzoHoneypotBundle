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

namespace Nzo\HoneypotBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Blank;

class HoneypotType extends AbstractType
{
    public const HONEYPOT_GROUP = 'honeypot';

    private const DEFAULT_MESSAGE = 'An error has occurred, please refresh the page and try again.';

    private const DEFAULT_ATTRIBUTES = [
        'autocomplete' => 'off',
        'tabindex' => -1,
        'aria-hidden' => 'true',
        'inert' => true,
        'style' => 'position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip-path: inset(50%); border: 0;',
    ];

    public function configureOptions(OptionsResolver $resolver): void
    {
        if (!$resolver->isDefined('constraints')) {
            throw new \LogicException('HoneypotType requires Symfony form validation. Enable framework.validation or add the ValidatorExtension to your form factory.');
        }

        $resolver->setDefaults([
            'required' => false,
            'mapped' => false,
            'data' => '',
            'trim' => false,
            'error_bubbling' => true,
            'label' => false,
            'honeypot_message' => self::DEFAULT_MESSAGE,
            'invalid_message' => static fn (Options $options): mixed => $options['honeypot_message'],
        ]);

        $resolver->setAllowedTypes('honeypot_message', 'string');
        $resolver->addNormalizer('attr', static fn (Options $options, array $attributes): array => $attributes + self::DEFAULT_ATTRIBUTES);
        $resolver->addNormalizer('constraints', static function (Options $options, array $constraints): array {
            /** @var string $message */
            $message = $options['honeypot_message'];

            return [new Blank(message: $message, groups: [Constraint::DEFAULT_GROUP, self::HONEYPOT_GROUP]), ...$constraints];
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        // A user cannot clear a value in the hidden field when retrying the form.
        $view->vars['value'] = '';
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'nzo_honeypot';
    }
}
