<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\Catalog\Product;

use Mage;
use Mage_Adminhtml_Block_Catalog_Product_Edit as Subject;
use Mage_Catalog_Model_Product;
use Mage_Core_Block_Abstract;
use Mage_Core_Controller_Request_Http;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Catalog\Product\EditTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class EditTest extends OpenMageTest
{
    use EditTrait;

    public static function provideHeaders(): iterable
    {
        yield 'existing product' => [
            5,
            'Shoe <b>',
            'Footwear & More',
            'Shoe &lt;b&gt; (Footwear &amp; More)',
        ];
        yield 'set name with markup' => [
            5,
            'Shoe',
            '<img src=x onerror=alert(document.domain)>',
            'Shoe (&lt;img src=x onerror=alert(document.domain)&gt;)',
        ];
        yield 'new product, set name with markup' => [
            null,
            '',
            '<svg onload=alert(1)>',
            'New Product (&lt;svg onload=alert(1)&gt;)',
        ];
        yield 'no set' => [5, 'Shoe', '', 'Shoe'];
    }

    /**
     * @group Block
     */
    #[DataProvider('provideHeaders')]
    public function testGetHeaderEscapesProductAndSetName(?int $productId, string $productName, string $setName, string $expected): void
    {
        $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['getId', 'getName']);
        $product->method('getId')->willReturn($productId);
        $product->method('getName')->willReturn($productName);

        $subject = $this->createPartialMock(Subject::class, ['getProduct', 'getAttributeSetName']);
        $subject->method('getProduct')->willReturn($product);
        $subject->method('getAttributeSetName')->willReturn($setName);

        self::assertSame($expected, $subject->getHeader());
    }

    public static function provideStoreParams(): iterable
    {
        yield 'store with route parameters' => ['1/filter/abc/limit/200', '/catalog_product/index/store/1/'];
        yield 'plain store' => ['2', '/catalog_product/index/store/2/'];
        yield 'not a number' => ['filter/abc', '/catalog_product/index/store/0/'];
    }

    /**
     * The product editor opens without a secret key, and its "Back" URL is signed for the admin's session:
     * only the numeric store id may be passed on, so the request cannot add route parameters to it.
     */
    #[DataProvider('provideStoreParams')]
    #[Group('Block')]
    public function testBackButtonOnlyPassesTheStoreId(string $store, string $expectedPath): void
    {
        $originalRequest = Mage::app()->getRequest();
        $request = new Mage_Core_Controller_Request_Http();
        $request->setModuleName('admin')->setRouteName('adminhtml')
            ->setControllerName('catalog_product')->setActionName('edit')
            ->setParams(['store' => $store]);
        Mage::app()->setRequest($request);

        try {
            $product = $this->createPartialMock(Mage_Catalog_Model_Product::class, ['getId', 'isReadonly', 'isDeleteable', 'isDuplicable']);
            $product->method('getId')->willReturn(null);
            $product->method('isReadonly')->willReturn(true);
            $product->method('isDeleteable')->willReturn(false);
            $product->method('isDuplicable')->willReturn(false);

            $subject = $this->createPartialMock(Subject::class, ['getProduct']);
            $subject->method('getProduct')->willReturn($product);
            $subject->setLayout(Mage::app()->getLayout());

            $button = $subject->getChild('back_button');
        } finally {
            Mage::app()->setRequest($originalRequest);
        }

        self::assertInstanceOf(Mage_Core_Block_Abstract::class, $button);
        $onclick = (string) $button->getData('onclick');

        self::assertStringContainsString($expectedPath, $onclick);
        self::assertStringNotContainsString('/filter/', $onclick);
        self::assertStringNotContainsString('/limit/', $onclick);
    }
}
