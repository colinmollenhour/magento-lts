<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\SalesRule\Model;

use Generator;
use Mage;
use Mage_Core_Model_Store;
use Mage_Sales_Model_Quote;
use Mage_Sales_Model_Quote_Address;
use Mage_Sales_Model_Quote_Payment;
use Mage_SalesRule_Model_Rule;
use Mage_SalesRule_Model_Validator as Subject;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\SalesRule\Model\ValidatorTrait;
use ReflectionMethod;
use ReflectionProperty;

final class ValidatorTest extends OpenMageTest
{
    use ValidatorTrait;

    private const RULE_ID = 5;

    /**
     * A whole-cart fixed discount applied to shipping is granted once per quote, not once per
     * multishipping address.
     *
     * @dataProvider provideCartFixedShippingData
     * @param list<int>         $addressIds  addresses in collect order
     * @param null|int          $usedByItems address whose items already took the rule
     * @param array<int, float> $expected    shipping discount per address id
     * @group Model
     */
    public function testCartFixedShippingDiscount(bool $isMultiShipping, array $addressIds, ?int $usedByItems, array $expected): void
    {
        $subject = $this->createPartialMock(Subject::class, ['_canProcessRule', '_maintainAddressCouponCode', '_addDiscountDescription']);
        $subject->method('_canProcessRule')->willReturn(true);
        $subject->method('_maintainAddressCouponCode')->willReturnSelf();
        $subject->method('_addDiscountDescription')->willReturnSelf();

        $rule = new Mage_SalesRule_Model_Rule();
        $rule->setIdFieldName('rule_id')
            ->setId(self::RULE_ID)
            ->setRuleId(self::RULE_ID)
            ->setSimpleAction(Mage_SalesRule_Model_Rule::CART_FIXED_ACTION)
            ->setDiscountAmount(50)
            ->setApplyToShipping(1);
        $subject->setWebsiteId(1)->setCustomerGroupId(1)->setCouponCode('');
        (new ReflectionProperty($subject, '_rules'))->setValue($subject, ['1_1_' => [$rule]]);

        if ($usedByItems !== null) {
            $subject->setCartFixedRuleUsedForAddress(self::RULE_ID, $usedByItems);
        }

        $store = $this->createPartialMock(Mage_Core_Model_Store::class, ['convertPrice', 'roundPrice']);
        $store->method('convertPrice')->willReturnArgument(0);
        $store->method('roundPrice')->willReturnCallback(static fn($price): float => round((float) $price, 2));

        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getStore']);
        $quote->method('getStore')->willReturn($store);
        $quote->setIdFieldName('entity_id')->setIsMultiShipping($isMultiShipping);

        $actual = [];
        foreach ($addressIds as $addressId) {
            $address = new Mage_Sales_Model_Quote_Address();
            $address->setIdFieldName('address_id')
                ->setId($addressId)
                ->setQuote($quote)
                ->setCartFixedRules([])
                ->setShippingAmount(20)
                ->setBaseShippingAmount(20)
                ->setShippingDiscountAmount(0)
                ->setBaseShippingDiscountAmount(0);

            $subject->processShippingAmount($address);
            $actual[$addressId] = (float) $address->getBaseShippingDiscountAmount();
        }

        self::assertSame($expected, $actual);
    }

    /**
     * A rule valid in one totals collection is validated again in the next collection of the same request,
     * so that it follows a change of the quote in between (here the payment method). Within one collection
     * the result stays cached and shared by the collectors.
     *
     * @group Model
     */
    public function testRulesAreValidatedAgainOnEachCollectionOfTheAddress(): void
    {
        $registryKey = '_singleton/salesrule/validator';
        $previous = Mage::registry($registryKey);
        Mage::unregister($registryKey);
        $subject = new Subject();
        Mage::register($registryKey, $subject);

        try {
            $rule = $this->paymentMethodRule('checkmo');
            $otherRule = $this->paymentMethodRule('checkmo');
            // rules loaded for two website, customer group and coupon combinations
            (new ReflectionProperty($subject, '_rules'))->setValue($subject, ['1_1_' => [$rule], '1_2_' => [$otherRule]]);

            $payment = new Mage_Sales_Model_Quote_Payment();
            $payment->setMethod('checkmo');
            $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getPayment']);
            $quote->method('getPayment')->willReturn($payment);
            $quote->setIdFieldName('entity_id');

            $address = new Mage_Sales_Model_Quote_Address();
            $address->setIdFieldName('address_id')->setId(7)->setQuote($quote);
            // another address of a multishipping quote
            $otherAddress = new Mage_Sales_Model_Quote_Address();
            $otherAddress->setIdFieldName('address_id')->setId(8)->setQuote($quote);

            $canProcessRule = new ReflectionMethod($subject, '_canProcessRule');

            Mage::dispatchEvent('sales_quote_address_collect_totals_before', ['quote_address' => $address]);
            self::assertTrue($canProcessRule->invoke($subject, $rule, $address));
            self::assertTrue($canProcessRule->invoke($subject, $otherRule, $address));
            self::assertTrue($canProcessRule->invoke($subject, $rule, $otherAddress));

            $payment->setMethod('banktransfer');

            // same collection: the cached result is reused
            self::assertTrue($canProcessRule->invoke($subject, $rule, $address));

            Mage::dispatchEvent('sales_quote_address_collect_totals_before', ['quote_address' => $address]);
            self::assertFalse($rule->hasIsValidForAddress($address));
            self::assertFalse($otherRule->hasIsValidForAddress($address));
            self::assertTrue($rule->hasIsValidForAddress($otherAddress));
            self::assertFalse($canProcessRule->invoke($subject, $rule, $address));
            self::assertFalse($canProcessRule->invoke($subject, $otherRule, $address));
        } finally {
            Mage::unregister($registryKey);
            if ($previous !== null) {
                Mage::register($registryKey, $previous);
            }
        }
    }

    /**
     * The applied rules of an address come from its latest collection only
     *
     * @group Model
     */
    public function testResetClearsTheAppliedRulesOfTheAddressOnEveryCollection(): void
    {
        $subject = new Subject();
        $quote = new Mage_Sales_Model_Quote();
        $address = new Mage_Sales_Model_Quote_Address();
        $address->setQuote($quote);

        $subject->reset($address);
        $address->setAppliedRuleIds('5');
        $quote->setAppliedRuleIds('5');

        $subject->reset($address);

        self::assertSame('', $address->getAppliedRuleIds());
        // the quote gathers the rules of all its addresses, it is cleared when its own collection starts
        self::assertSame('5', $quote->getAppliedRuleIds());
    }

    private function paymentMethodRule(string $method): Mage_SalesRule_Model_Rule
    {
        $rule = $this->createPartialMock(Mage_SalesRule_Model_Rule::class, ['afterLoad']);
        $rule->method('afterLoad')->willReturnSelf();
        $rule->setIdFieldName('rule_id')
            ->setId(self::RULE_ID)
            ->setCouponType(Mage_SalesRule_Model_Rule::COUPON_TYPE_NO_COUPON)
            ->setUsesPerCustomer(0);
        $rule->getConditions()->loadArray([
            'type' => 'salesrule/rule_condition_combine',
            'aggregator' => 'all',
            'value' => '1',
            'conditions' => [[
                'type' => 'salesrule/rule_condition_address',
                'attribute' => 'payment_method',
                'operator' => '==',
                'value' => $method,
            ]],
        ]);

        return $rule;
    }

    /**
     * @return Generator<string, array<mixed>>
     */
    public static function provideCartFixedShippingData(): Generator
    {
        yield 'single address' => [false, [1], null, [1 => 20.0]];
        yield 'multishipping: first address only' => [true, [1, 2, 3], null, [1 => 20.0, 2 => 0.0, 3 => 0.0]];
        yield 'multishipping: address whose items took the rule' => [true, [1, 2, 3], 2, [1 => 0.0, 2 => 20.0, 3 => 0.0]];
    }
}
