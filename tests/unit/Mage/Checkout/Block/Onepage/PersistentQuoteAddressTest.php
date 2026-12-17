<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Checkout\Block\Onepage;

use Mage;
use Mage_Checkout_Block_Onepage_Billing;
use Mage_Checkout_Block_Onepage_Shipping;
use Mage_Checkout_Model_Session;
use Mage_Customer_Model_Session;
use Mage_Sales_Model_Quote;
use Mage_Sales_Model_Quote_Address;
use OpenMage\Tests\Unit\OpenMageTest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The billing and shipping forms of one page checkout are not prefilled with the addresses, date of birth, gender
 * and tax/VAT number of a quote customer who is not logged in. A persistent shopping cart gives a visitor who is
 * not logged in the quote of the customer it remembers.
 */
final class PersistentQuoteAddressTest extends OpenMageTest
{
    private const CHECKOUT_SESSION_KEY = '_singleton/checkout/session';

    private const CUSTOMER_SESSION_KEY = '_singleton/customer/session';

    private const OWNER_ID = 7;

    protected function tearDown(): void
    {
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        parent::tearDown();
    }

    #[DataProvider('provideSession')]
    public function testBillingFormShowsTheQuoteDataOnlyToItsCustomerOrAGuest(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId, bool $expectHidden): void
    {
        [$quote, $billing] = $this->setUpQuote($isLoggedIn, $loggedInCustomerId, $quoteCustomerId);

        $subject = new Mage_Checkout_Block_Onepage_Billing();

        self::assertSame($expectHidden, $subject->isQuoteOfOtherCustomer());
        $address = $subject->getAddress();
        if ($expectHidden) {
            self::assertNotSame($billing, $address);
            self::assertNotSame($quote, $address->getQuote());
            self::assertNull($address->getId());
            self::assertNull($address->getData('street'));
            self::assertNull($address->getTelephone());
            self::assertNull($address->getEmail());
            self::assertSame('', $subject->getQuoteCustomerDob());
            self::assertNull($subject->getQuoteCustomerGender());
            self::assertSame('', $subject->getQuoteCustomerTaxvat());
        } else {
            self::assertSame($billing, $address);
            self::assertSame('1980-01-02 00:00:00', $subject->getQuoteCustomerDob());
            self::assertSame('2', $subject->getQuoteCustomerGender());
            self::assertSame('DE123', $subject->getQuoteCustomerTaxvat());
        }
    }

    #[DataProvider('provideSession')]
    public function testShippingFormShowsTheQuoteAddressOnlyToItsCustomerOrAGuest(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId, bool $expectHidden): void
    {
        $shipping = $this->setUpQuote($isLoggedIn, $loggedInCustomerId, $quoteCustomerId)[2];

        $address = (new Mage_Checkout_Block_Onepage_Shipping())->getAddress();

        if ($expectHidden) {
            self::assertNotSame($shipping, $address);
            self::assertNull($address->getData('street'));
            self::assertNull($address->getTelephone());
        } else {
            self::assertSame($shipping, $address);
        }
    }

    /**
     * The persistent billing templates take the date of birth and gender from the block, not from the quote
     */
    #[DataProvider('providePersistentBillingTemplate')]
    public function testPersistentBillingTemplateUsesTheBlockGetters(string $template): void
    {
        $source = (string) file_get_contents(Mage::getBaseDir('design') . '/frontend/' . $template);

        self::assertStringNotContainsString('getQuote()->getCustomerDob()', $source);
        self::assertStringNotContainsString('getQuote()->getCustomerGender()', $source);
        self::assertStringNotContainsString('getQuote()->getCustomerTaxvat()', $source);
        self::assertStringContainsString('$_dob->setDate($this->getQuoteCustomerDob())', $source);
        self::assertStringContainsString('$_gender->setGender($this->getQuoteCustomerGender())', $source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePersistentBillingTemplate(): iterable
    {
        yield 'base' => ['base/default/template/persistent/checkout/onepage/billing.phtml'];
        yield 'rwd' => ['rwd/default/template/persistent/checkout/onepage/billing.phtml'];
    }

    /**
     * @return iterable<string, array{bool, ?int, ?int, bool}>
     */
    public static function provideSession(): iterable
    {
        yield 'persistent cart of the owner, not logged in' => [false, null, self::OWNER_ID, true];
        yield 'other customer logged in' => [true, 8, self::OWNER_ID, true];
        yield 'owner logged in' => [true, self::OWNER_ID, self::OWNER_ID, false];
        yield 'guest' => [false, null, null, false];
    }

    /**
     * @return array{Mage_Sales_Model_Quote, Mage_Sales_Model_Quote_Address, Mage_Sales_Model_Quote_Address}
     */
    private function setUpQuote(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId): array
    {
        $customerSession = $this->createPartialMock(Mage_Customer_Model_Session::class, ['isLoggedIn', 'getId']);
        $customerSession->method('isLoggedIn')->willReturn($isLoggedIn);
        $customerSession->method('getId')->willReturn($loggedInCustomerId);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        Mage::register(self::CUSTOMER_SESSION_KEY, $customerSession);

        $billing = new Mage_Sales_Model_Quote_Address();
        $billing->setData(['firstname' => 'Jane', 'lastname' => 'Owner', 'middlename' => 'Q', 'street' => '1 Private Road', 'telephone' => '555-0100', 'email' => 'owner@example.com']);

        $shipping = new Mage_Sales_Model_Quote_Address();
        $shipping->setData(['firstname' => 'Jane', 'street' => '2 Private Road', 'telephone' => '555-0101']);

        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getBillingAddress', 'getShippingAddress', 'isVirtual']);
        $quote->method('isVirtual')->willReturn(false);
        $quote->method('getBillingAddress')->willReturn($billing);
        $quote->method('getShippingAddress')->willReturn($shipping);
        $quote->setCustomerId($quoteCustomerId);
        $quote->setCustomerDob('1980-01-02 00:00:00');
        $quote->setCustomerGender('2');
        $quote->setCustomerTaxvat('DE123');

        $checkoutSession = $this->createPartialMock(Mage_Checkout_Model_Session::class, ['getQuote']);
        $checkoutSession->method('getQuote')->willReturn($quote);
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::register(self::CHECKOUT_SESSION_KEY, $checkoutSession);

        return [$quote, $billing, $shipping];
    }
}
