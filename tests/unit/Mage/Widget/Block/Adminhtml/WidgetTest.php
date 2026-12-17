<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Widget\Block\Adminhtml;

use Mage;
use Mage_Core_Controller_Request_Http;
use Mage_Widget_Block_Adminhtml_Widget as Subject;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Widget\Block\Adminhtml\WidgetTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The widget insertion form passes the target editor's element id from the request to its script.
 */
final class WidgetTest extends OpenMageTest
{
    use WidgetTrait;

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

    #[DataProvider('provideTargetIds')]
    #[Group('Block')]
    public function testTargetIdIsPrintedAsJavaScriptString(string $targetId, string $expected): void
    {
        $request = new Mage_Core_Controller_Request_Http();
        $request->setModuleName('admin')->setRouteName('adminhtml')
            ->setControllerName('widget')->setActionName('index')
            ->setParams(['widget_target_id' => $targetId]);
        Mage::app()->setRequest($request);

        $script = (new Subject())->getFormScripts();

        self::assertStringContainsString(', ' . $expected . ');', $script);
        self::assertSame(1, substr_count($script, '</script'));
        self::assertSame(2, substr_count($script, '"widget_options'));
    }
}
