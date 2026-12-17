<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\Widget\Grid\Column\Filter;

use Mage;
use Mage_Adminhtml_Block_Widget_Grid;
use Mage_Adminhtml_Block_Widget_Grid_Column;
use Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Date as Subject;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\Widget\Grid\Column\Filter\DateTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * A "from" or "to" value that is not a valid date is shown again as entered. It comes from the request (the
 * grid's filter parameter), so it must be HTML-escaped in the input's value attribute.
 */
final class DateTest extends OpenMageTest
{
    use DateTrait;

    public static function provideFilterValues(): iterable
    {
        $markup = '"><img src=x onerror=alert(1)>';
        $escaped = '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;';

        yield 'markup in from, valid to' => [
            ['from' => $markup, 'to' => '01/01/2026', 'locale' => 'en_US'],
            $escaped,
            '01/01/2026',
        ];
        yield 'valid from, markup in to' => [
            ['from' => '01/01/2026', 'to' => $markup, 'locale' => 'en_US'],
            '01/01/2026',
            $escaped,
        ];
        yield 'single quote and ampersand' => [
            ['from' => "x' onfocus='alert(1)", 'to' => 'a&b', 'locale' => 'en_US'],
            'x&#039; onfocus=&#039;alert(1)',
            'a&amp;b',
        ];
        yield 'valid dates are kept' => [
            ['from' => '12/01/2026', 'to' => '12/31/2026', 'locale' => 'en_US'],
            '12/01/2026',
            '12/31/2026',
        ];
    }

    /**
     * @param array<string, string> $value
     */
    #[DataProvider('provideFilterValues')]
    #[Group('Block')]
    public function testGetEscapedValueEscapesEnteredText(array $value, string $expectedFrom, string $expectedTo): void
    {
        $subject = $this->createSubject($value);

        self::assertSame($expectedFrom, $subject->getEscapedValue('from'));
        self::assertSame($expectedTo, $subject->getEscapedValue('to'));
    }

    /**
     * @param array<string, string> $value
     */
    #[DataProvider('provideFilterValues')]
    #[Group('Block')]
    public function testGetHtmlPrintsEscapedValues(array $value, string $expectedFrom, string $expectedTo): void
    {
        $html = $this->createSubject($value)->getHtml();

        self::assertStringContainsString('name="added_at[from]"', $html);
        self::assertStringContainsString(' value="' . $expectedFrom . '" class="input-text no-changes"/>', $html);
        self::assertStringContainsString(' value="' . $expectedTo . '" class="input-text no-changes"/>', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringNotContainsString("value=\"x'", $html);
    }

    #[Group('Block')]
    public function testGetEscapedValueWithoutValue(): void
    {
        $subject = $this->createSubject(null);

        self::assertSame('', $subject->getEscapedValue('from'));
        self::assertSame('', $subject->getEscapedValue('to'));
    }

    /**
     * @param null|array<string, string> $value
     */
    private function createSubject(?array $value): Subject
    {
        $grid = new Mage_Adminhtml_Block_Widget_Grid();
        $grid->setId('testGrid');

        $column = new Mage_Adminhtml_Block_Widget_Grid_Column();
        $column->setLayout(Mage::app()->getLayout());
        $column->setId('added_at');
        $column->setGrid($grid);

        $subject = new Subject();
        $subject->setColumn($column);
        $subject->setValue($value);

        return $subject;
    }
}
