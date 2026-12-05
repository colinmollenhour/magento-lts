<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\SalesRule\Model;

use Mage;
use Mage_Sales_Model_Order;
use Mage_Sales_Model_Quote;
use Mage_SalesRule_Model_Observer as Subject;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\SalesRule\Model\ObserverTrait;
use ReflectionMethod;
use Varien_Event;
use Varien_Event_Observer;

final class ObserverTest extends OpenMageTest
{
    use ObserverTrait;

    public function testOrdersWithoutRuleOrCouponAreNotCounted(): void
    {
        $subject = new Subject();
        $order = new Mage_Sales_Model_Order();
        $order->setQuoteId(5)->setDiscountAmount(0)->setAppliedRuleIds('0,');

        // returns before any database access
        self::assertSame($subject, $subject->sales_order_afterPlace($this->observer($order)));
        self::assertFalse($this->isQuoteCounted($subject, $order));
    }

    /**
     * Free shipping only rules give no discount amount, their coupons are counted all the same (#4757)
     *
     * @dataProvider provideHasAppliedRulesData
     */
    public function testOrdersAreCountedWhateverTheirDiscountAmount(bool $expected, ?string $appliedRuleIds, ?string $couponCode): void
    {
        $subject = new Subject();
        $order = new Mage_Sales_Model_Order();
        $order->setDiscountAmount(0)->setAppliedRuleIds($appliedRuleIds)->setCouponCode($couponCode);

        self::assertSame($expected, (new ReflectionMethod($subject, '_hasAppliedRules'))->invoke($subject, $order));
    }

    public function testOnlyTheFirstOrderOfAQuoteIsCheckedAgainstTheLimits(): void
    {
        $subject = new Subject();
        $first = (new Mage_Sales_Model_Order())->setQuoteId(5);
        $second = (new Mage_Sales_Model_Order())->setQuoteId(5);
        $otherQuote = (new Mage_Sales_Model_Order())->setQuoteId(6);

        self::assertFalse($this->isQuoteCounted($subject, $first));

        (new ReflectionMethod($subject, '_setQuoteCounted'))->invoke($subject, $first);

        // multishipping places further orders of the same quote, which was validated only once
        self::assertTrue($this->isQuoteCounted($subject, $second));
        self::assertFalse($this->isQuoteCounted($subject, $otherQuote));
    }

    public function testOrdersWithoutQuoteAreAlwaysCheckedAgainstTheLimits(): void
    {
        $subject = new Subject();
        $order = new Mage_Sales_Model_Order();

        (new ReflectionMethod($subject, '_setQuoteCounted'))->invoke($subject, $order);

        self::assertFalse($this->isQuoteCounted($subject, $order));
    }

    /**
     * The quote gathers the applied rules of its addresses, so a new collection of its totals starts empty
     *
     * @group Model
     */
    public function testQuoteAppliedRulesAreClearedWhenItsCollectionStarts(): void
    {
        $config = Mage::app()->getConfig()->getNode('global/events/sales_quote_collect_totals_before/observers/salesrule');
        self::assertNotFalse($config);
        self::assertSame('salesrule/observer', (string) $config->class);
        self::assertSame('resetQuoteAppliedRules', (string) $config->method);

        $quote = new Mage_Sales_Model_Quote();
        $quote->setAppliedRuleIds('5,6');

        $observer = new Varien_Event_Observer(['event' => new Varien_Event(['quote' => $quote])]);

        $subject = new Subject();
        self::assertSame($subject, $subject->resetQuoteAppliedRules($observer));
        self::assertSame('', $quote->getAppliedRuleIds());
    }

    private function isQuoteCounted(Subject $subject, Mage_Sales_Model_Order $order): bool
    {
        return (bool) (new ReflectionMethod($subject, '_isQuoteCounted'))->invoke($subject, $order);
    }

    private function observer(Mage_Sales_Model_Order $order): Varien_Event_Observer
    {
        return new Varien_Event_Observer(['event' => new Varien_Event(['order' => $order])]);
    }
}
