<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\Report;

use Mage_Adminhtml_Block_Report_Grid as Subject;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Report\GridTrait;
use PHPUnit\Framework\Attributes\Group;
use Varien_Data_Collection;

final class GridTest extends OpenMageTest
{
    use GridTrait;

    /**
     * The "From" and "To" dates come from the grid's filter parameter as entered; the template must
     * HTML-escape them in the inputs' value attributes.
     */
    #[Group('Block')]
    public function testTemplateEscapesDateFilterValues(): void
    {
        $subject = $this->createPartialMock(Subject::class, [
            'getCollection', 'canDisplayContainer', 'getStoreSwitcherVisibility',
            'getDateFilterVisibility', 'getPeriods', 'getRefreshButtonHtml', 'getDateFormat', 'getExportVisibility',
            'getColumns', 'getHeadersVisibility', 'getFilterVisibility', 'getEmptyText', 'getCountTotals', '_beforeToHtml',
        ]);
        $subject->method('getCollection')->willReturn(new Varien_Data_Collection());
        $subject->method('canDisplayContainer')->willReturn(true);
        $subject->method('getStoreSwitcherVisibility')->willReturn(false);
        $subject->method('getDateFilterVisibility')->willReturn(true);
        $subject->method('getPeriods')->willReturn([]);
        $subject->method('getExportVisibility')->willReturn(false);
        $subject->method('getColumns')->willReturn([]);
        $subject->method('getHeadersVisibility')->willReturn(false);
        $subject->method('getFilterVisibility')->willReturn(false);
        $subject->method('getCountTotals')->willReturn(false);
        $subject->method('_beforeToHtml')->willReturnSelf();

        $subject->setFilter('report_from', '"><img src=x onerror=alert(1)>');
        $subject->setFilter('report_to', '12/31/2026');
        $subject->setArea('adminhtml')->setTemplate('report/grid.phtml');

        $html = $subject->toHtml();

        self::assertStringContainsString(
            'name="report_from" value="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;"',
            $html,
        );
        self::assertStringContainsString('name="report_to"  value="12/31/2026"', $html);
        self::assertStringNotContainsString('<img src=x', $html);
    }
}
