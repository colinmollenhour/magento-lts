<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Catalog\Product\Edit\Tab\Alerts;

use Generator;

trait StockTrait
{
    /**
     * @return Generator<string, array{bool}>
     */
    public static function provideCustomersAllowedData(): Generator
    {
        yield 'manage customers allowed' => [true];
        yield 'manage customers denied' => [false];
    }
}
