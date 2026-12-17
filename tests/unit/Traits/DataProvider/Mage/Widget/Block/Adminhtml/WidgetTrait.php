<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Traits\DataProvider\Mage\Widget\Block\Adminhtml;

trait WidgetTrait
{
    public static function provideTargetIds(): iterable
    {
        yield 'plain element id' => ['page_content', '"page_content"'];
        yield 'quotes and markup' => [
            'x");alert(1);("</script><b>',
            '"x\\u0022);alert(1);(\\u0022\\u003C\\/script\\u003E\\u003Cb\\u003E"',
        ];
        yield 'single quote and ampersand' => ["a'b&c", '"a\\u0027b\\u0026c"'];
    }
}
