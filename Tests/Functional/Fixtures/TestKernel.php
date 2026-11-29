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

namespace Nzo\HoneypotBundle\Tests\Functional\Fixtures;

use Nzo\HoneypotBundle\NzoHoneypotBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpKernel\Kernel;
use Twig\Environment;

class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private readonly string $cacheDir)
    {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new TwigBundle(), new NzoHoneypotBundle()];
    }

    public function getCacheDir(): string
    {
        return $this->cacheDir;
    }

    public function getLogDir(): string
    {
        return $this->cacheDir . '/log';
    }

    /**
     * Each test boots a kernel in its own cache directory: a unique container class keeps
     * the lazy proxies of a previous kernel, whose directory was removed, out of the autoloader.
     */
    protected function getContainerClass(): string
    {
        return parent::getContainerClass() . substr(hash('xxh128', $this->cacheDir), 0, 8);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'form' => ['enabled' => true],
            'validation' => ['enabled' => true],
            'csrf_protection' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        ]);
        $container->extension('twig', ['default_path' => __DIR__]);

        $container->services()
            ->alias(FormFactoryInterface::class, 'form.factory')->public()
            ->alias(Environment::class, 'twig')->public();
    }
}
