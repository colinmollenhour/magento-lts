<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\Tag\Tag;

use Mage;
use Mage_Adminhtml_Block_Tag_Tag_Edit as Subject;
use Mage_Core_Controller_Request_Http;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Tag\Tag\EditTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;

/**
 * The "Back" button URL is signed for the admin's session: ids taken from the request must not add route
 * parameters to it.
 */
final class EditTest extends OpenMageTest
{
    use EditTrait;

    public static function provideBackParams(): iterable
    {
        yield 'customer id with route parameters' => ['customer_id', '1/filter/abc/tab/x', '/customer/edit/id/1/'];
        yield 'product id with route parameters' => ['product_id', '5/filter/abc/tab/x', '/catalog_product/edit/id/5/'];
        yield 'customer id that is not a number' => ['customer_id', 'filter/abc/tab/x', '/tag/index/'];
    }

    #[DataProvider('provideBackParams')]
    #[Group('Block')]
    public function testBackButtonOnlyPassesTheId(string $param, string $value, string $expectedPath): void
    {
        $originalRequest = Mage::app()->getRequest();
        $request = new Mage_Core_Controller_Request_Http();
        $request->setModuleName('admin')->setRouteName('adminhtml')
            ->setControllerName('tag')->setActionName('edit')
            ->setParams([$param => $value]);
        Mage::app()->setRequest($request);

        try {
            $subject = new Subject(); // @phpstan-ignore new.deprecatedClass, method.deprecatedClass
        } finally {
            Mage::app()->setRequest($originalRequest);
        }

        $buttons = (new ReflectionProperty($subject, '_buttons'))->getValue($subject);
        $onclick = '';
        foreach ($buttons as $level) {
            if (isset($level['back'])) {
                $onclick = (string) $level['back']['onclick'];
            }
        }

        self::assertStringContainsString($expectedPath, $onclick);
        self::assertStringNotContainsString('/filter/', $onclick);
        self::assertStringNotContainsString('/tab/', $onclick);
    }
}
