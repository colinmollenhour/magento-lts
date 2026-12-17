<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Adminhtml\Block\System\Convert\Profile\Edit\Tab;

use Mage_Adminhtml_Block_System_Convert_Profile_Edit_Tab_Run as Subject;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Block\System\Convert\Profile\Edit\Tab\RunTrait;

/**
 * The Run tab lists the file names found in var/import: it prints them escaped (GHSA-wxmj-wx8w-gmwx)
 */
final class RunTest extends OpenMageTest
{
    use RunTrait;

    /**
     * @group Block
     */
    public function testTemplateEscapesImportedFileNames(): void
    {
        $html = $this->render(['"><img src=x onerror=alert(1)>.csv', 'a b.csv']);

        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString(
            '<option value="&quot;&gt;&lt;img src=x onerror=alert(1)&gt;.csv">&quot;&gt;&lt;img src=x onerror=alert(1)&gt;.csv</option>',
            $html,
        );
        self::assertStringContainsString('<option value="a b.csv">a b.csv</option>', $html);
    }

    /**
     * The selected file name is one path segment of the run URL
     *
     * @group Block
     */
    public function testTemplateEncodesSelectedFileNameInRunUrl(): void
    {
        $html = $this->render([]);

        self::assertStringContainsString("url += 'files/' + encodeURIComponent(file) + '/';", $html);
    }

    /**
     * @param list<string> $files
     */
    private function render(array $files): string
    {
        $subject = $this->getMockBuilder(Subject::class)
            ->onlyMethods(['getImportedFiles', 'getProfileId', 'getRunButtonHtml'])
            ->getMock();
        $subject->method('getImportedFiles')->willReturn($files);
        $subject->method('getProfileId')->willReturn(1);
        $subject->method('getRunButtonHtml')->willReturn('');
        $subject->setArea('adminhtml');

        return $subject->toHtml();
    }
}
