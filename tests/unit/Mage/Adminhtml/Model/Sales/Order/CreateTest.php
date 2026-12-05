<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Model\Sales\Order;

use Mage;
use Mage_Adminhtml_Model_Sales_Order_Create as Subject;
use Mage_Adminhtml_Model_Session_Quote;
use Mage_Core_Exception;
use Mage_Core_Model_Store;
use Mage_Payment_Model_Method_Abstract;
use Mage_Sales_Model_Quote;
use Mage_Sales_Model_Quote_Address;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Model\Sales\Order\CreateTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionMethod;
use Varien_Object;

final class CreateTest extends OpenMageTest
{
    use CreateTrait;

    /**
     * Error messages that _validate() added to the session
     *
     * @var string[]
     */
    private array $sessionErrors = [];

    /**
     * The order comment cannot point the quote at another gift message.
     *
     * @group Model
     */
    public function testImportPostDataIgnoresCommentGiftMessageId(): void
    {
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, []);
        $quote->setGiftMessageId(3);

        $subject = $this->createPartialMock(Subject::class, ['getQuote']);
        $subject->method('getQuote')->willReturn($quote);

        $subject->importPostData(['comment' => ['customer_note' => 'Leave at the door', 'gift_message_id' => '99']]);

        self::assertSame('Leave at the door', $quote->getCustomerNote());
        self::assertSame(3, $quote->getGiftMessageId());
    }

    /**
     * A posted address cannot point the order at another gift message.
     *
     * @group Model
     */
    public function testSetShippingAddressIgnoresGiftMessageId(): void
    {
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['isVirtual', 'setShippingAddress']);
        $quote->method('isVirtual')->willReturn(true);
        $quote->expects(self::once())->method('setShippingAddress')->with(self::callback(
            static fn(Mage_Sales_Model_Quote_Address $address): bool => $address->getCity() === 'Springfield'
                && !$address->hasData('gift_message_id'),
        ))->willReturnSelf();

        $subject = $this->createPartialMock(Subject::class, ['getQuote', '_getAddressFormAttributeCodes']);
        $subject->method('getQuote')->willReturn($quote);
        $subject->method('_getAddressFormAttributeCodes')->willReturn(['city']);

        $subject->setShippingAddress(['city' => 'Springfield', 'gift_message_id' => '99']);
    }

    /**
     * The order comment sets only the customer note: a posted quote id, store, customer or total is ignored.
     *
     * @group Model
     */
    #[DataProvider('provideUnofferedCommentKeys')]
    public function testImportPostDataCopiesOnlyTheCustomerNoteOntoTheQuote(string $key, mixed $value): void
    {
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, []);
        $quote->setData($key, 'unchanged');

        $subject = $this->createPartialMock(Subject::class, ['getQuote']);
        $subject->method('getQuote')->willReturn($quote);

        $subject->importPostData(['comment' => [
            'customer_note' => 'Leave at the door',
            'customer_note_notify' => '1',
            $key => $value,
        ]]);

        self::assertSame('unchanged', $quote->getData($key));
        self::assertSame('Leave at the door', $quote->getCustomerNote());
        self::assertTrue($quote->getCustomerNoteNotify());
    }

    /**
     * Keys the order create form does not post are not copied onto the create model.
     *
     * @group Model
     */
    public function testImportPostDataIgnoresUnofferedOrderKeys(): void
    {
        $subject = $this->createPartialMock(Subject::class, ['getQuote']);
        $subject->method('getQuote')->willReturn($this->createPartialMock(Mage_Sales_Model_Quote::class, []));

        $subject->importPostData(['send_confirmation' => '1', 'quote' => ['entity_id' => '545'], 'store_id' => '2']);

        self::assertSame('1', $subject->getSendConfirmation());
        self::assertFalse($subject->hasData('quote'));
        self::assertFalse($subject->hasData('store_id'));
    }

    /**
     * Extensions accept more posted keys through config.
     *
     * @group Model
     */
    public function testImportPostDataAcceptsKeysAddedInConfig(): void
    {
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, []);
        $subject = $this->createPartialMock(Subject::class, ['getQuote']);
        $subject->method('getQuote')->willReturn($quote);

        Mage::app()->getConfig()->setNode(Subject::XML_PATH_POST_DATA_KEYS . '/comment/delivery_window', '');
        try {
            self::assertContains('delivery_window', $subject->getPostDataKeys('comment'));
            $subject->importPostData(['comment' => ['delivery_window' => 'mornings', 'entity_id' => '545']]);
        } finally {
            $node = Mage::app()->getConfig()->getNode('adminhtml/sales/order/create');
            unset($node->post_data);
        }

        self::assertSame('mornings', $quote->getDeliveryWindow());
        self::assertNull($quote->getData('entity_id'));
    }

    /**
     * A posted address sets only the form's fields: a posted address id, quote id or total is ignored.
     *
     * @group Model
     */
    #[DataProvider('provideUnofferedAddressKeys')]
    public function testSetBillingAddressCopiesOnlyTheFormFields(string $key, mixed $value): void
    {
        $billingAddress = null;
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['setBillingAddress']);
        $quote->expects(self::once())->method('setBillingAddress')->willReturnCallback(
            static function (Mage_Sales_Model_Quote_Address $address) use (&$billingAddress, $quote) {
                $billingAddress = $address;
                return $quote;
            },
        );

        $subject = $this->createAddressSubject($quote);
        $subject->setBillingAddress(['city' => 'Springfield', 'save_in_address_book' => '1', $key => $value]);

        self::assertInstanceOf(Mage_Sales_Model_Quote_Address::class, $billingAddress);
        self::assertFalse($billingAddress->hasData($key));
        self::assertSame('Springfield', $billingAddress->getCity());
        self::assertSame(1, $billingAddress->getSaveInAddressBook());
    }

    /**
     * The customer address id is kept only for an address of the customer the order is for.
     *
     * @group Model
     */
    public function testSetBillingAddressKeepsOnlyTheCustomersOwnAddressId(): void
    {
        $addresses = [];
        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['setBillingAddress']);
        $quote->method('setBillingAddress')->willReturnCallback(
            static function (Mage_Sales_Model_Quote_Address $address) use (&$addresses, $quote) {
                $addresses[] = $address;
                return $quote;
            },
        );

        $subject = $this->createAddressSubject($quote);
        $subject->method('_isSessionCustomerAddress')->willReturnCallback(static fn($id): bool => (string) $id === '5');

        $subject->setBillingAddress(['city' => 'Springfield', 'customer_address_id' => '5']);
        $subject->setBillingAddress(['city' => 'Springfield', 'customer_address_id' => '77']);

        self::assertSame('5', $addresses[0]->getCustomerAddressId());
        self::assertFalse($addresses[1]->hasData('customer_address_id'));
    }

    /**
     * Posted payment data goes through the method's assignData(): record ids and gateway state are ignored.
     *
     * @group Model
     */
    #[DataProvider('provideInternalPaymentKeys')]
    public function testAssignPaymentDataIgnoresInternalKeys(string $key, mixed $value): void
    {
        $payment = Mage::getModel('sales/quote_payment');
        $payment->setData($key, 'unchanged');

        $quote = $this->createQuote(['getPayment']);
        $quote->method('getPayment')->willReturn($payment);
        $payment->setQuote($quote);

        $subject = $this->createPartialMock(Subject::class, ['getQuote']);
        $subject->method('getQuote')->willReturn($quote);

        $subject->assignPaymentData(['method' => 'purchaseorder', 'po_number' => 'PO-7', $key => $value]);

        self::assertSame('purchaseorder', $payment->getMethod());
        self::assertSame('PO-7', $payment->getPoNumber());
        self::assertSame('unchanged', $payment->getData($key));
    }

    /**
     * An order cannot be placed with a payment method that is not offered for admin orders.
     *
     * @group Model
     */
    public function testValidateRefusesPaymentMethodNotForAdminOrders(): void
    {
        $subject = $this->createValidateSubject('purchaseorder', $this->createMethod('purchaseorder', false));

        try {
            $this->invokeValidate($subject);
            self::fail('The order was not refused.');
        } catch (Mage_Core_Exception) {
            self::assertSame(['Payment method is not available.'], $this->sessionErrors);
        }
    }

    /**
     * The check accepts a method that is offered for admin orders.
     *
     * @group Model
     */
    public function testValidateAcceptsPaymentMethodForAdminOrders(): void
    {
        $subject = $this->createValidateSubject('purchaseorder', $this->createMethod('purchaseorder', true));

        $this->invokeValidate($subject);
        self::assertSame([], $this->sessionErrors);
    }

    /**
     * The check runs on the method the order is placed with, not on an instance cached for an earlier method.
     *
     * @group Model
     */
    public function testValidateChecksTheMethodTheOrderIsPlacedWith(): void
    {
        $subject = $this->createValidateSubject('paypal_express', $this->createMethod('purchaseorder', true));

        try {
            $this->invokeValidate($subject);
            self::fail('The order was not refused.');
        } catch (Mage_Core_Exception) {
            self::assertSame(['Payment method is not available.'], $this->sessionErrors);
        }
    }

    /**
     * Changing the payment method drops the instance of the previous one.
     *
     * @group Model
     */
    public function testSetPaymentMethodDropsTheInstanceOfThePreviousMethod(): void
    {
        $payment = Mage::getModel('sales/quote_payment');
        $payment->setMethod('purchaseorder')->setMethodInstance($this->createMethod('purchaseorder', true));

        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getPayment']);
        $quote->method('getPayment')->willReturn($payment);

        $subject = $this->createPartialMock(Subject::class, ['getQuote']);
        $subject->method('getQuote')->willReturn($quote);

        $subject->setPaymentMethod('purchaseorder');
        self::assertTrue($payment->hasMethodInstance());

        $subject->setPaymentMethod('checkmo');
        self::assertFalse($payment->hasMethodInstance());
    }

    /**
     * A quote mock that is constructed, so that it has its resource
     *
     * @param  list<non-empty-string>            $methods
     * @return Mage_Sales_Model_Quote&MockObject
     */
    private function createQuote(array $methods): Mage_Sales_Model_Quote
    {
        return $this->getMockBuilder(Mage_Sales_Model_Quote::class)->onlyMethods($methods)->getMock();
    }

    /**
     * @return MockObject&Subject
     */
    private function createAddressSubject(Mage_Sales_Model_Quote $quote): Subject
    {
        $subject = $this->createPartialMock(Subject::class, [
            'getQuote', 'getShippingAddress', '_getAddressFormAttributeCodes', '_setQuoteAddress', '_isSessionCustomerAddress',
        ]);
        $subject->method('getQuote')->willReturn($quote);
        $subject->method('getShippingAddress')->willReturn($this->createPartialMock(Mage_Sales_Model_Quote_Address::class, []));
        $subject->method('_getAddressFormAttributeCodes')->willReturn(['city', 'street']);
        $subject->method('_setQuoteAddress')->willReturnSelf();

        return $subject;
    }

    private function createMethod(string $code, bool $usableInAdmin): Mage_Payment_Model_Method_Abstract
    {
        $method = $this->createPartialMock(
            Mage_Payment_Model_Method_Abstract::class,
            ['getCode', 'isAvailable', 'isApplicableToQuote', 'validate'],
        );
        $method->method('getCode')->willReturn($code);
        $method->method('isAvailable')->willReturn(true);
        $method->method('isApplicableToQuote')->willReturnCallback(
            static fn($quote, int $checks): bool => $usableInAdmin
                || ($checks & Mage_Payment_Model_Method_Abstract::CHECK_USE_INTERNAL) === 0,
        );
        $method->method('validate')->willReturnSelf();

        return $method;
    }

    private function createValidateSubject(string $paymentMethod, Mage_Payment_Model_Method_Abstract $cachedInstance): Subject
    {
        $payment = Mage::getModel('sales/quote_payment');
        $payment->setMethod($paymentMethod)->setMethodInstance($cachedInstance);

        $quote = $this->createQuote(['getAllItems', 'isVirtual', 'getPayment']);
        $quote->method('getAllItems')->willReturn([new Varien_Object()]);
        $quote->method('isVirtual')->willReturn(true);
        $quote->method('getPayment')->willReturn($payment);
        $payment->setQuote($quote);

        $store = $this->createPartialMock(Mage_Core_Model_Store::class, ['getId']);
        $store->method('getId')->willReturn(1);

        // The session quote's customer and store, and its error messages
        $this->sessionErrors = [];
        $session = $this->createPartialMock(Mage_Adminhtml_Model_Session_Quote::class, ['getStore', 'addError']);
        $session->setCustomerId(1);
        $session->method('getStore')->willReturn($store);
        $session->method('addError')->willReturnCallback(function (string $message) use ($session) {
            $this->sessionErrors[] = $message;
            return $session;
        });

        $subject = $this->createPartialMock(Subject::class, ['getQuote', 'getSession']);
        $subject->method('getQuote')->willReturn($quote);
        $subject->method('getSession')->willReturn($session);

        return $subject;
    }

    private function invokeValidate(Subject $subject): void
    {
        (new ReflectionMethod($subject, '_validate'))->invoke($subject);
    }
}
