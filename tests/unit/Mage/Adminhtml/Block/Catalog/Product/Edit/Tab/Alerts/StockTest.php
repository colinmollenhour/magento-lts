<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\Catalog\Product\Edit\Tab\Alerts;

use Mage;
use Mage_Admin_Model_Session;
use Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Alerts_Stock as Subject;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Catalog\Product\Edit\Tab\Alerts\StockTrait;
use ReflectionMethod;

final class StockTest extends OpenMageTest
{
    use StockTrait;

    private const SESSION_KEY = '_singleton/admin/session';

    private mixed $previousSession = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousSession = Mage::registry(self::SESSION_KEY);
    }

    protected function tearDown(): void
    {
        Mage::unregister(self::SESSION_KEY);
        if ($this->previousSession !== null) {
            Mage::register(self::SESSION_KEY, $this->previousSession);
        }

        parent::tearDown();
    }

    /**
     * The subscribed customers are loaded and rendered only for admins with Manage Customers,
     * wherever a layout places the grid.
     *
     * @dataProvider provideCustomersAllowedData
     * @group Block
     */
    public function testSubscribersNeedManageCustomers(bool $customersAllowed): void
    {
        $session = $this->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
        $session->method('isAllowed')->willReturnCallback(
            static fn(string $resource): bool => $resource === 'catalog/products'
                || ($customersAllowed && $resource === 'customer/manage'),
        );
        Mage::unregister(self::SESSION_KEY);
        Mage::register(self::SESSION_KEY, $session);

        $subject = $this->createPartialMock(Subject::class, ['_prepareColumns', '_prepareMassactionBlock', '_prepareCollection', 'renderView']);
        $subject->method('_prepareColumns')->willReturnSelf();
        $subject->method('_prepareMassactionBlock')->willReturnSelf();
        $subject->expects($customersAllowed ? self::once() : self::never())->method('_prepareCollection')->willReturnSelf();
        $subject->method('renderView')->willReturn('<table id="alertStock_table"></table>');
        $subject->setTemplate('widget/grid.phtml');

        (new ReflectionMethod($subject, '_beforeToHtml'))->invoke($subject);
        $html = (new ReflectionMethod($subject, '_toHtml'))->invoke($subject);

        self::assertSame($customersAllowed, $subject->canViewSubscribers());
        self::assertSame($customersAllowed, str_contains($html, 'alertStock_table'));
    }
}
