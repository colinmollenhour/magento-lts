<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Checkout\Controllers;

use Mage;
use Mage_Checkout_Model_Session;
use Mage_Checkout_Model_Type_Onepage;
use Mage_Checkout_OnepageController as Subject;
use Mage_Core_Controller_Request_Http;
use Mage_Core_Controller_Response_Http;
use Mage_Customer_Model_Session;
use Mage_Sales_Model_Quote;
use OpenMage\Tests\Unit\OpenMageTest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The one page checkout steps act only on the quote of the customer who is logged in, or on a guest quote. A
 * persistent shopping cart gives a visitor who is not logged in the quote of the customer it remembers.
 */
final class OnepageControllerPersistentQuoteTest extends OpenMageTest
{
    private const CHECKOUT_SESSION_KEY = '_singleton/checkout/session';

    private const CUSTOMER_SESSION_KEY = '_singleton/customer/session';

    private const ONEPAGE_KEY = '_singleton/checkout/type_onepage';

    private const OWNER_ID = 7;

    private const ADDRESS_ID = '5';

    private ?string $previousRequestMethod = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousRequestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    protected function tearDown(): void
    {
        if ($this->previousRequestMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->previousRequestMethod;
        }

        Mage::unregister(self::ONEPAGE_KEY);
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        parent::tearDown();
    }

    /**
     * @group Controller
     */
    #[DataProvider('provideSession')]
    public function testSaveBillingRequiresTheQuoteOfTheLoggedInCustomer(bool $isLoggedIn, ?int $loggedInCustomerId, ?int $quoteCustomerId, bool $expectRefused): void
    {
        $customerSession = $this->createPartialMock(Mage_Customer_Model_Session::class, ['isLoggedIn', 'getId']);
        $customerSession->method('isLoggedIn')->willReturn($isLoggedIn);
        $customerSession->method('getId')->willReturn($loggedInCustomerId);
        Mage::unregister(self::CUSTOMER_SESSION_KEY);
        Mage::register(self::CUSTOMER_SESSION_KEY, $customerSession);

        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['hasItems']);
        $quote->method('hasItems')->willReturn(true);
        $quote->setCustomerId($quoteCustomerId);

        $checkoutSession = $this->createPartialMock(Mage_Checkout_Model_Session::class, ['getQuote', 'addNotice']);
        $checkoutSession->method('getQuote')->willReturn($quote);
        $checkoutSession->expects($expectRefused ? self::once() : self::never())->method('addNotice')
            ->with('To proceed to Checkout, please log in using your email address.')
            ->willReturnSelf();
        Mage::unregister(self::CHECKOUT_SESSION_KEY);
        Mage::register(self::CHECKOUT_SESSION_KEY, $checkoutSession);

        $billing = ['firstname' => 'Jane'];
        $onepage = $this->getMockBuilder(Mage_Checkout_Model_Type_Onepage::class)
            ->onlyMethods(['saveBilling'])
            ->getMock();
        $onepage->expects($expectRefused ? self::never() : self::once())->method('saveBilling')
            ->with($billing, self::ADDRESS_ID)
            ->willReturn(['error' => 1, 'message' => 'stop']);
        Mage::unregister(self::ONEPAGE_KEY);
        Mage::register(self::ONEPAGE_KEY, $onepage);

        $request = new Mage_Core_Controller_Request_Http('http://localhost/checkout/onepage/saveBilling');
        $request->setActionName('saveBilling');
        $request->setParam('form_key', Mage::getSingleton('core/session')->getFormKey());
        $request->setPost([
            'billing' => $billing,
            'billing_address_id' => self::ADDRESS_ID,
            'form_key' => Mage::getSingleton('core/session')->getFormKey(),
        ]);

        $response = $this->createPartialMock(Mage_Core_Controller_Response_Http::class, ['sendResponse']);
        $response->expects($expectRefused ? self::once() : self::never())->method('sendResponse');

        (new Subject($request, $response))->saveBillingAction();

        $headers = [];
        foreach ($response->getHeaders() as $header) {
            $headers[$header['name']] = $header['value'];
        }

        if ($expectRefused) {
            self::assertSame('403 Session Expired', $headers['Http/1.1'] ?? null);
            self::assertSame('true', $headers['Login-Required'] ?? null);
        } else {
            self::assertArrayNotHasKey('Login-Required', $headers);
        }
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
}
