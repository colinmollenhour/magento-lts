<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Catalog\Product\Edit;

use Generator;

trait TabsTrait
{
    /**
     * Price alerts allowed, stock alerts allowed, grouped product, Manage Customers granted, expected result.
     *
     * @return Generator<string, array{bool, bool, bool, bool, bool}>
     */
    public static function provideCanShowProductAlertsData(): Generator
    {
        yield 'price alerts, with customers' => [true, false, false, true, true];
        yield 'stock alerts, with customers' => [false, true, false, true, true];
        yield 'both alerts, with customers' => [true, true, false, true, true];
        yield 'price alerts, without customers' => [true, false, false, false, false];
        yield 'stock alerts, without customers' => [false, true, false, false, false];
        yield 'both alerts, without customers' => [true, true, false, false, false];
        yield 'alerts disabled, with customers' => [false, false, false, true, false];
        yield 'grouped product, with customers' => [true, true, true, true, false];
    }
}
