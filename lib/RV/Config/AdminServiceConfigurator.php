<?php

/*
+---------------------------------------------------------------------------+
| Revive Adserver                                                           |
| http://www.revive-adserver.com                                            |
|                                                                           |
| Copyright: See the COPYRIGHT.txt file.                                    |
| License: GPLv2 or later, see the LICENSE.txt file.                        |
+---------------------------------------------------------------------------+
*/

namespace RV\Config;

use League\Flysystem\Filesystem;
use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Ftp\FtpConnectionOptions;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\Visibility;
use RV\DependencyInjection\Compiler\Html5ZipManagerPass;
use RV\Manager\Html5ZipManager;
use RV\Parser\DomainParser;
use RV\Parser\Html5\AdobeEdgeParser;
use RV\Parser\Html5\MetaParser;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class AdminServiceConfigurator
{
    /**
     * Configure services that are not used by the delivery scripts.
     *
     * @param ContainerBuilder $container
     *
     * @return ContainerBuilder
     */
    public static function configure(ContainerBuilder $container)
    {
        $container
            ->register('filesystem.visibility', PortableVisibilityConverter::class)
            ->setFactory([PortableVisibilityConverter::class, 'fromArray'])
            ->addArgument([])
            ->addArgument(Visibility::PUBLIC);

        $container
            ->register('filesystem.adapter.local', LocalFilesystemAdapter::class)
            ->addArgument('%store.webDir%')
            ->addArgument(new Reference('filesystem.visibility'))
            ->addArgument(0);

        $container
            ->register('filesystem.ftp.options', FtpConnectionOptions::class)
            ->setFactory([FtpConnectionOptions::class, 'fromArray'])
            ->addArgument([
                'host' => '%store.ftpHost%',
                'username' => '%store.ftpUsername%',
                'password' => '%store.ftpPassword%',
                'root' => '%store.ftpPath%',
                'passive' => (bool) $container->getParameter('store.ftpPassive'),
            ]);

        $container
            ->register('filesystem.adapter.ftp', FtpAdapter::class)
            ->addArgument(new Reference('filesystem.ftp.options'))
            ->addArgument(null)
            ->addArgument(null)
            ->addArgument(new Reference('filesystem.visibility'));

        $container
            ->register('filesystem', Filesystem::class)
            ->setPublic(true)
            ->addArgument(new Reference(
                $container->getParameter('store.mode') ?
                'filesystem.adapter.ftp' : // store.mode 1: FTP
                'filesystem.adapter.local', // store.mode 0: Local
            ))
            ->addArgument(['visibility' => Visibility::PUBLIC, 'directory_visibility' => Visibility::PUBLIC]);

        $container
            ->addCompilerPass(new Html5ZipManagerPass())
            ->register('html5.zip.manager', Html5ZipManager::class)
            ->setPublic(true)
            ->addArgument(new Reference('filesystem'));

        $container
            ->register('html5.parser.meta', MetaParser::class)
            ->addTag('html5.parser', ['priority' => 0]);

        $container
            ->register('html5.parser.adobe_edge', AdobeEdgeParser::class)
            ->addTag('html5.parser', ['priority' => 5]);

        $container
            ->register('cache.adapter.fs', FilesystemAdapter::class)
            ->addArgument('')
            ->addArgument($container->getParameter('delivery.cacheExpire'))
            ->addArgument(MAX_PATH . '/var/cache')
        ;

        $container
            ->register('cache.psr16', Psr16Cache::class)
            ->setPublic(true)
            ->addArgument(new Reference('cache.adapter.fs'))
        ;

        $container
            ->register('domain.parser', DomainParser::class)
            ->setPublic(true)
            ->addArgument(new Reference('cache.psr16'))
        ;

        return $container;
    }
}
