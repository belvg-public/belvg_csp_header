<?php
/**
 * BelVG CSP Manager — unit test bootstrap.
 *
 * The production classes guard on _PS_VERSION_ and some reference PrestaShop
 * globals (\Context, \Tools). For pure unit tests we define the constant and a
 * couple of minimal stubs so the classes can load without booting PrestaShop.
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '9.0.0');
}

// Minimal \Context stub so ContextResolver can be exercised in isolation.
if (!class_exists('Context')) {
    class Context
    {
        public $controller;
        public $link;

        /** @var Context|null */
        public static $instance;

        public static function getContext(): Context
        {
            if (self::$instance === null) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        public static function reset(): void
        {
            self::$instance = null;
        }
    }
}

require __DIR__ . '/../vendor/autoload.php';
