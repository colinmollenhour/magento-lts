<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\Review;

use Mage;
use Mage_Adminhtml_Block_Review_Edit as Subject;
use Mage_Core_Controller_Request_Http;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Review\EditTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;

/**
 * The review editor opens without a secret key, and its buttons carry URLs signed for the admin's session.
 * Ids taken from the request must not add route parameters (a "/" in the value starts a new one) to them.
 */
final class EditTest extends OpenMageTest
{
    use EditTrait;

    private ?Mage_Core_Controller_Request_Http $originalRequest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalRequest = Mage::app()->getRequest();
    }

    protected function tearDown(): void
    {
        if ($this->originalRequest instanceof Mage_Core_Controller_Request_Http) {
            Mage::app()->setRequest($this->originalRequest);
        }

        parent::tearDown();
    }

    public static function provideBackParams(): iterable
    {
        yield 'customer id with route parameters' => [
            'customerId',
            '1/filter/abc/tab/customer_info_tabs_wishlist',
            '/customer/edit/id/1/',
        ];
        yield 'product id with route parameters' => [
            'productId',
            '5/store/1/filter/abc',
            '/catalog_product/edit/id/5/',
        ];
        yield 'plain customer id' => ['customerId', '42', '/customer/edit/id/42/'];
        yield 'plain product id' => ['productId', '42', '/catalog_product/edit/id/42/'];
    }

    #[DataProvider('provideBackParams')]
    #[Group('Block')]
    public function testBackButtonOnlyPassesTheId(string $param, string $value, string $expectedPath): void
    {
        $this->setRequest([$param => $value]);

        $url = $this->getBackUrl(new Subject());

        self::assertStringContainsString($expectedPath, $url);
        self::assertStringNotContainsString('/filter/', $url);
        self::assertStringNotContainsString('/tab/', $url);
        self::assertStringNotContainsString('/store/', $url);
    }

    public static function provideNonNumericIds(): iterable
    {
        yield 'customer' => ['customerId', 'filter/abc'];
        yield 'product' => ['productId', 'x/filter/abc'];
        yield 'zero' => ['customerId', '0'];
        yield 'negative' => ['customerId', '-1'];
    }

    #[DataProvider('provideNonNumericIds')]
    #[Group('Block')]
    public function testBackButtonIgnoresInvalidIds(string $param, string $value): void
    {
        $this->setRequest([$param => $value]);

        $url = $this->getBackUrl(new Subject());

        self::assertStringContainsString('/catalog_product_review/index/', $url);
        self::assertStringNotContainsString('/filter/', $url);
    }

    #[Group('Block')]
    public function testDeleteUrlOnlyPassesTheReviewId(): void
    {
        $this->setRequest(['id' => '5/id/7/ret/pending']);

        $subject = $this->getMockBuilder(Subject::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $url = $subject->getDeleteUrl();

        self::assertStringContainsString('/catalog_product_review/delete/id/5/', $url);
        self::assertStringNotContainsString('/id/7/', $url);
        self::assertStringNotContainsString('/ret/', $url);
    }

    private function getBackUrl(Subject $subject): string
    {
        $buttons = (new ReflectionProperty($subject, '_buttons'))->getValue($subject);
        $onclick = '';
        foreach ($buttons as $level) {
            if (isset($level['back'])) {
                $onclick = (string) $level['back']['onclick'];
            }
        }

        self::assertMatchesRegularExpression("#^setLocation\\('[^']*'\\)\$#", $onclick);

        return substr($onclick, strlen("setLocation('"), -2);
    }

    /**
     * @param array<string, string> $params
     */
    private function setRequest(array $params): void
    {
        $request = new Mage_Core_Controller_Request_Http();
        $request->setModuleName('admin')->setRouteName('adminhtml')
            ->setControllerName('catalog_product_review')->setActionName('edit')
            ->setParams($params);
        Mage::app()->setRequest($request);
    }
}
