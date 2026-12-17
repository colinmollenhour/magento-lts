<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Checkout\Model\Type;

use Mage;
use Mage_Checkout_Model_Session;
use Mage_Checkout_Model_Type_Onepage as Subject;
use Mage_Core_Model_Config;
use Mage_Customer_Model_Session;
use Mage_Sales_Model_Quote;
use Mage_Sales_Model_Quote_Address;
use OpenMage\Tests\Unit\OpenMageTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionProperty;

/**
 * One page checkout uses the address book and the email of the quote's customer only when that customer is logged
 * in. A persistent shopping cart gives a visitor who is not logged in the quote of the customer it remembers.
 */
final class OnepagePersistentQuoteTest extends OpenMageTest
{
    private const CHECKOUT_SESSION_KEY = '_singleton/checkout/session';

    private const CUSTOMER_SESSION_KEY = '_singleton/customer/session';

    private const OWNER_ID = OnepagePersistentQuoteTestAddressFixture::CUSTOMER_ID;

    private const ADDRESS_ID = OnepagePersistentQuoteTestAddressFixture::ADDRESS_ID;

    private const INVALID_ADDRESS = ['error' => 1, 'message' => 'Customer Address is not valid.'];

    /**
     * Returned by the quote address's validate(), which ends the save right after the step under test
     */
    private const STOP = ['error' => 1, 'message' => ['stop']];

    /**
     * @var array<string, mixed>
     */
    private array $previousClassNameCache = [];

    protected function setUp(): void
    {
        parent::setUp();
        $cache = new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache');
        $this->previousClassNameCache = $cache->getValue(Mage::getConfig());
        $override = $this->previousClassNameCache;
        $override['global/models']['customer']['address'] = OnepagePersistentQuoteTestAddressFixture::class;
        $override['global/models']['customer']['form'] = OnepagePersistentQuoteTestFormFixture::class;
        $cache->setValue(Mage::getConfig(), $override);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache'))
            ->setValue(Mage::getConfig(), $this->previousClassNameCache);
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        parent::tearDown();
    }

    #[DataProvider('provideSession')]
    public function testIsQuoteOfOtherCustomer(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId, bool $isOther): void
    {
        $subject = $this->createSubject($isLoggedIn, $loggedInCustomerId, $this->createQuote($quoteCustomerId));

        self::assertSame($isOther, $subject->isQuoteOfOtherCustomer());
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

    #[DataProvider('provideAddressBookSession')]
    public function testSaveBillingImportsOnlyAnAddressOfTheLoggedInCustomer(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId, bool $expectImported): void
    {
        $billing = $this->createQuoteAddress();
        $quote = $this->createQuote($quoteCustomerId, $billing);
        $subject = $this->createSubject($isLoggedIn, $loggedInCustomerId, $quote);

        $result = $subject->saveBilling(['use_for_shipping' => 1], self::ADDRESS_ID);

        self::assertSame($expectImported ? self::STOP : self::INVALID_ADDRESS, $result);
        self::assertSame($expectImported ? '1 Private Road' : null, $billing->getData('street'));
        self::assertSame($expectImported ? 'owner@example.com' : null, $billing->getEmail());
    }

    #[DataProvider('provideAddressBookSession')]
    public function testSaveShippingImportsOnlyAnAddressOfTheLoggedInCustomer(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId, bool $expectImported): void
    {
        $shipping = $this->createQuoteAddress();
        $quote = $this->createQuote($quoteCustomerId, null, $shipping);
        $subject = $this->createSubject($isLoggedIn, $loggedInCustomerId, $quote);

        $result = $subject->saveShipping(['same_as_billing' => 0], self::ADDRESS_ID);

        self::assertSame($expectImported ? self::STOP : self::INVALID_ADDRESS, $result);
        self::assertSame($expectImported ? '1 Private Road' : null, $shipping->getData('street'));
    }

    /**
     * @return iterable<string, array{bool, ?int, ?int, bool}>
     */
    public static function provideAddressBookSession(): iterable
    {
        yield 'persistent cart of the owner, not logged in' => [false, null, self::OWNER_ID, false];
        yield 'other customer logged in, quote of the owner' => [true, 8, self::OWNER_ID, false];
        yield 'owner logged in, quote of another customer' => [true, self::OWNER_ID, 8, false];
        yield 'guest' => [false, null, null, false];
        yield 'owner logged in' => [true, self::OWNER_ID, self::OWNER_ID, true];
    }

    #[DataProvider('provideEmailSession')]
    public function testSaveBillingFallsBackToTheQuoteEmailOnlyForTheLoggedInCustomerOrAGuest(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId, ?string $expectedEmail): void
    {
        $billing = $this->createQuoteAddress();
        $quote = $this->createQuote($quoteCustomerId, $billing);
        $quote->setCustomerEmail('quote@example.com');

        $subject = $this->createSubject($isLoggedIn, $loggedInCustomerId, $quote);

        $result = $subject->saveBilling(['firstname' => 'Visitor'], 0);

        self::assertSame(self::STOP, $result);
        self::assertSame($expectedEmail, $billing->getEmail());
    }

    /**
     * @return iterable<string, array{bool, ?int, ?int, ?string}>
     */
    public static function provideEmailSession(): iterable
    {
        yield 'persistent cart of the owner, not logged in' => [false, null, self::OWNER_ID, null];
        yield 'owner logged in' => [true, self::OWNER_ID, self::OWNER_ID, 'quote@example.com'];
        yield 'guest' => [false, null, null, 'quote@example.com'];
    }

    private function createSubject(bool $isLoggedIn, ?int $loggedInCustomerId, Mage_Sales_Model_Quote $quote): Subject
    {
        $customerSession = $this->createPartialMock(Mage_Customer_Model_Session::class, ['isLoggedIn', 'getId']);
        $customerSession->method('isLoggedIn')->willReturn($isLoggedIn);
        $customerSession->method('getId')->willReturn($loggedInCustomerId);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        Mage::register(self::CUSTOMER_SESSION_KEY, $customerSession);

        $checkoutSession = $this->createPartialMock(Mage_Checkout_Model_Session::class, ['getQuote']);
        $checkoutSession->method('getQuote')->willReturn($quote);
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::register(self::CHECKOUT_SESSION_KEY, $checkoutSession);

        return (new Subject())->setQuote($quote);
    }

    /**
     * @return Mage_Sales_Model_Quote&MockObject
     */
    private function createQuote(?int $customerId, ?Mage_Sales_Model_Quote_Address $billing = null, ?Mage_Sales_Model_Quote_Address $shipping = null): Mage_Sales_Model_Quote
    {
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getBillingAddress', 'getShippingAddress']);
        $quote->method('getBillingAddress')->willReturn($billing ?? $this->createQuoteAddress());
        $quote->method('getShippingAddress')->willReturn($shipping ?? $this->createQuoteAddress());
        $quote->setIdFieldName('entity_id');
        $quote->setId(3);
        $quote->setCustomerId($customerId);
        return $quote;
    }

    /**
     * @return Mage_Sales_Model_Quote_Address&MockObject
     */
    private function createQuoteAddress(): Mage_Sales_Model_Quote_Address
    {
        $address = $this->createPartialMock(Mage_Sales_Model_Quote_Address::class, ['validate']);
        $address->method('validate')->willReturn(['stop']);
        return $address;
    }
}
