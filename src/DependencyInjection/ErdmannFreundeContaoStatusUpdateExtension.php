<?php

declare(strict_types=1);

/*
 * This file is part of erdmannfreunde/contao-status-update-bundle.
 *
 * (c) Erdmann & Freunde <https://erdmann-freunde.de>
 *
 * @license LGPL-3.0-or-later
 */

namespace ErdmannFreunde\ContaoStatusUpdateBundle\DependencyInjection;

use ErdmannFreunde\ContaoStatusUpdateBundle\Feed\FeedSynchronizer;
use ErdmannFreunde\ContaoStatusUpdateBundle\Mailer\NotificationMailer;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

class ErdmannFreundeContaoStatusUpdateExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../../config'));
        $loader->load('services.yaml');

        $container->getDefinition(FeedSynchronizer::class)->setArgument('$feedUrl', $config['feed_url']);
        $container->getDefinition(NotificationMailer::class)
            ->setArgument('$sender', $config['sender'])
            ->setArgument('$senderName', $config['sender_name'])
        ;
    }

    public function getAlias(): string
    {
        return 'erdmannfreunde_contao_status_update';
    }
}
