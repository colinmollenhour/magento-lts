<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Persistent\Model;

use Mage;
use Mage_Checkout_Model_Session;
use Mage_Customer_Model_Group;
use Mage_Customer_Model_Session;
use Mage_Payment_Model_Method_Checkmo;
use Mage_Payment_Model_Method_Abstract;
use Mage_Paypal_Model_Method_Agreement;
use Mage_Persistent_Helper_Session;
use Mage_Persistent_Model_Session;
use Mage_Sales_Model_Quote;
use Mage_Sales_Model_Quote_Address;
use OpenMage\Tests\Unit\OpenMageTest;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Varien_Data_Collection;
use Varien_Event;
use Varien_Event_Observer;

/**
 * A quote that a persistent shopping cart visitor makes a guest quote keeps none of the remembered customer's data,
 * and that visitor is not offered the customer's billing agreements before logging in.
 */
final class ObserverPersistentQuoteTest extends OpenMageTest
{
    private const CHECKOUT_SESSION_KEY = '_singleton/checkout/session';

    private const CUSTOMER_SESSION_KEY = '_singleton/customer/session';

    protected function tearDown(): void
    {
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        parent::tearDown();
    }

    public function testSetQuoteGuestClearsEveryCustomerFieldOfTheQuote(): void
    {
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, [
            'getPaymentsCollection', 'getAddressesCollection', 'removeAllAddresses', 'getShippingAddress',
            'getBillingAddress', 'collectTotals', 'save',
        ]);
        $quote->method('getPaymentsCollection')->willReturn(new Varien_Data_Collection());
        $quote->method('getAddressesCollection')->willReturn(new Varien_Data_Collection());
        $quote->method('removeAllAddresses')->willReturnSelf();
        $quote->method('getShippingAddress')->willReturn(new Mage_Sales_Model_Quote_Address());
        $quote->method('getBillingAddress')->willReturn(new Mage_Sales_Model_Quote_Address());
        $quote->method('collectTotals')->willReturnSelf();
        $quote->expects(self::once())->method('save')->willReturnSelf();
        $quote->setIdFieldName('entity_id');
        $quote->setId(3);
        $quote->addData([
            'customer_id'           => 7,
            'customer_email'        => 'owner@example.com',
            'customer_prefix'       => 'Dr.',
            'customer_firstname'    => 'Jane',
            'customer_middlename'   => 'Q',
            'customer_lastname'     => 'Owner',
            'customer_suffix'       => 'Jr.',
            'customer_group_id'     => 1,
            'customer_tax_class_id' => 3,
            'customer_taxvat'       => 'DE123',
            'customer_dob'          => '1980-01-02 00:00:00',
            'customer_gender'       => 2,
        ]);

        $checkoutSession = $this->createPartialMock(Mage_Checkout_Model_Session::class, ['getQuote']);
        $checkoutSession->method('getQuote')->willReturn($quote);
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::register(self::CHECKOUT_SESSION_KEY, $checkoutSession);

        $persistentSession = $this->createPartialMock(Mage_Persistent_Model_Session::class, ['removePersistentCookie']);
        $persistentSession->expects(self::once())->method('removePersistentCookie')->willReturnSelf();
        $helper = $this->createPartialMock(Mage_Persistent_Helper_Session::class, ['getSession']);
        $helper->method('getSession')->willReturn($persistentSession);

        (new ObserverPersistentQuoteTestObserverFixture($helper))->setQuoteGuest();

        foreach ([
            'customer_id', 'customer_email', 'customer_prefix', 'customer_firstname', 'customer_middlename',
            'customer_lastname', 'customer_suffix', 'customer_tax_class_id', 'customer_taxvat', 'customer_dob',
            'customer_gender',
        ] as $key) {
            self::assertNull($quote->getData($key), $key);
        }

        self::assertSame(Mage_Customer_Model_Group::NOT_LOGGED_IN_ID, $quote->getData('customer_group_id'));
        self::assertTrue((bool) $quote->getIsActive());
    }

    /**
     * @param class-string<Mage_Payment_Model_Method_Abstract> $methodClass
     */
    #[DataProvider('providePaymentMethodState')]
    public function testBillingAgreementMethodsAreOffOnlyWhilePersistentVisitorIsNotLoggedIn(string $methodClass, bool $isPersistent, bool $isLoggedIn, bool $expectAvailable): void
    {
        $customerSession = $this->createPartialMock(Mage_Customer_Model_Session::class, ['isLoggedIn']);
        $customerSession->method('isLoggedIn')->willReturn($isLoggedIn);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        Mage::register(self::CUSTOMER_SESSION_KEY, $customerSession);

        $helper = $this->createPartialMock(Mage_Persistent_Helper_Session::class, ['isPersistent']);
        $helper->method('isPersistent')->willReturn($isPersistent);

        $result = new stdClass();
        $result->isAvailable = true;

        $observer = new Varien_Event_Observer();
        $observer->setEvent(new Varien_Event([
            'result'          => $result,
            'method_instance' => $this->createMock($methodClass),
            'quote'           => new Mage_Sales_Model_Quote(),
        ]));

        (new ObserverPersistentQuoteTestObserverFixture($helper))->disableBillingAgreementMethods($observer);

        self::assertSame($expectAvailable, $result->isAvailable);
    }

    /**
     * @return iterable<string, array{class-string<Mage_Payment_Model_Method_Abstract>, bool, bool, bool}>
     */
    public static function providePaymentMethodState(): iterable
    {
        yield 'billing agreement, persistent cart, not logged in' => [Mage_Paypal_Model_Method_Agreement::class, true, false, false];
        yield 'billing agreement, persistent cart, logged in' => [Mage_Paypal_Model_Method_Agreement::class, true, true, true];
        yield 'billing agreement, no persistent cart' => [Mage_Paypal_Model_Method_Agreement::class, false, false, true];
        yield 'other method, persistent cart, not logged in' => [Mage_Payment_Model_Method_Checkmo::class, true, false, true];
    }

    public function testBillingAgreementObserverIsRegisteredForTheStorefrontOnly(): void
    {
        $path = 'events/payment_method_is_active/observers/persistent';
        $config = Mage::getConfig();
        self::assertNotNull($config);
        $node = $config->getNode('frontend/' . $path);

        self::assertNotFalse($node);
        self::assertSame('persistent/observer', (string) $node->class);
        self::assertSame('disableBillingAgreementMethods', (string) $node->method);
        self::assertFalse($config->getNode('global/' . $path));
        self::assertFalse($config->getNode('adminhtml/' . $path));
    }
}
