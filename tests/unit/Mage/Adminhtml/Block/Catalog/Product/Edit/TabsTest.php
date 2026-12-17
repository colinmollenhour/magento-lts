<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\Catalog\Product\Edit;

use Mage;
use Mage_Admin_Model_Session;
use Mage_Adminhtml_Block_Catalog_Product_Edit_Tabs as Subject;
use Mage_Catalog_Model_Product;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Catalog\Product\Edit\TabsTrait;

final class TabsTest extends OpenMageTest
{
    use TabsTrait;

    private const SESSION_KEY = '_singleton/admin/session';

    private const ALERT_PATHS = ['catalog/productalert/allow_price', 'catalog/productalert/allow_stock'];

    private mixed $previousSession = null;

    /** @var array<string, mixed> */
    private array $previousConfig = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousSession = Mage::registry(self::SESSION_KEY);
        foreach (self::ALERT_PATHS as $path) {
            // Read first, so setConfig() updates the cached value
            $this->previousConfig[$path] = Mage::getStoreConfig($path);
        }
    }

    protected function tearDown(): void
    {
        Mage::unregister(self::SESSION_KEY);
        if ($this->previousSession !== null) {
            Mage::register(self::SESSION_KEY, $this->previousSession);
        }

        foreach ($this->previousConfig as $path => $value) {
            Mage::app()->getStore()->setConfig($path, $value);
        }

        parent::tearDown();
    }

    /**
     * The Product Alerts tab lists subscribed customers' names and emails, so it needs Manage Customers.
     *
     * @dataProvider provideCanShowProductAlertsData
     * @group Block
     */
    public function testCanShowProductAlerts(bool $allowPrice, bool $allowStock, bool $grouped, bool $customersAllowed, bool $expected): void
    {
        Mage::app()->getStore()->setConfig(self::ALERT_PATHS[0], $allowPrice ? '1' : '0');
        Mage::app()->getStore()->setConfig(self::ALERT_PATHS[1], $allowStock ? '1' : '0');

        $session = $this->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
        $session->method('isAllowed')->willReturnCallback(
            static fn(string $resource): bool => $resource === 'catalog/products'
                || ($customersAllowed && $resource === 'customer/manage'),
        );
        Mage::unregister(self::SESSION_KEY);
        Mage::register(self::SESSION_KEY, $session);

        $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['isGrouped']);
        $product->method('isGrouped')->willReturn($grouped);

        $subject = $this->createPartialMock(Subject::class, []);
        $subject->setData('product', $product);

        self::assertSame($expected, $subject->canShowProductAlerts());
    }
}
