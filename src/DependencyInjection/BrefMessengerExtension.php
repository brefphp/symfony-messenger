<?php declare(strict_types=1);

namespace Bref\Symfony\Messenger\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

class BrefMessengerExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
    }

    public function prepend(ContainerBuilder $container): void
    {
        $messengerConfigs = [
            ...array_column($container->getExtensionConfig('framework'), 'messenger'),
            // Since Symfony 8.2, Messenger can be configured with `messenger:` at the root
            ...$container->getExtensionConfig('messenger'),
        ];

        $container->setParameter('messenger.transports', $this->getMessengerTransports($messengerConfigs));
    }

    private function getMessengerTransports(array $messengerConfigs): array
    {
        $transportConfigs = array_filter(array_column($messengerConfigs, 'transports'));

        if (empty($transportConfigs)) {
            return [];
        }

        return array_merge(...$transportConfigs);
    }
}
