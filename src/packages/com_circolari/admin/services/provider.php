<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Categories\CategoryFactoryInterface;
use Joomla\CMS\Component\Router\RouterFactoryInterface;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\CategoryFactory;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\Extension\Service\Provider\RouterFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Pcrt\Component\Circolari\Administrator\Extension\CircolariComponent;

/**
 * Dice a Joomla come costruire il componente. Vale per l'amministrazione e per il sito:
 * Joomla legge sempre questo file, non ne cerca uno nella cartella del sito.
 */
return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new CategoryFactory('\\Pcrt\\Component\\Circolari'));
        $container->registerServiceProvider(new MVCFactory('\\Pcrt\\Component\\Circolari'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('\\Pcrt\\Component\\Circolari'));
        $container->registerServiceProvider(new RouterFactory('\\Pcrt\\Component\\Circolari'));

        $container->set(
            ComponentInterface::class,
            static function (Container $container) {
                $component = new CircolariComponent($container->get(ComponentDispatcherFactoryInterface::class));

                $component->setMVCFactory($container->get(MVCFactoryInterface::class));
                $component->setCategoryFactory($container->get(CategoryFactoryInterface::class));
                $component->setRouterFactory($container->get(RouterFactoryInterface::class));

                return $component;
            }
        );
    }
};
