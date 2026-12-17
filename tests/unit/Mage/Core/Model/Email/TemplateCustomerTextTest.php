<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Core\Model\Email;

use Mage;
use Mage_Admin_Helper_Block;
use Mage_Core_Model_Email_Template;
use OpenMage\Tests\Unit\OpenMageTest;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use Varien_Object;

/**
 * HTML transactional emails print text that comes from the customer or a third-party checkout (email address, name,
 * order comment, alert errors), and the comment that staff or an API client add to an order, invoice, shipment or
 * credit memo, escaped once, as the code that sends them passes it unescaped
 */
final class TemplateCustomerTextTest extends OpenMageTest
{
    private const TEXT = 'Tom & Jerry <a href="https://attacker.example/">Sign in</a>';

    /**
     * Inlining the CSS writes "&quot;" in text as a plain quote, which is the same text
     */
    private const ESCAPED = '#Tom &amp; Jerry &lt;a href=(?:"|&quot;)https://attacker\\.example/(?:"|&quot;)&gt;Sign in&lt;/a&gt;#';

    private const BLOCK_HELPER_KEY = '_helper/admin/block';

    private const COMMENT = "Tom & Jerry <b>shipped</b> <i>2</i> <u>boxes</u> <strong>today</strong><br />\n"
        . '<img src=x onerror=alert(1)> <a href="https://attacker.example/">Sign in</a>';

    /**
     * The bare formatting tags the admin comment history also shows are kept, the line break included; anything else
     * is printed as text. Inlining the CSS adds a style attribute to some of the tags.
     */
    private const COMMENT_ESCAPED = '#Tom &amp; Jerry <b>shipped</b> <i>2</i> <u>boxes</u> <strong(?: style="[^"]*")?>today</strong><br ?/?>\n'
        . '&lt;img src=x onerror=alert\\(1\\)&gt; &lt;a href=(?:"|&quot;)https://attacker\\.example/(?:"|&quot;)&gt;Sign in&lt;/a&gt;#';

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function provideTemplates(): iterable
    {
        $customer = new Varien_Object(['name' => 'Tom', 'email' => self::TEXT, 'is_change_email' => true]);
        $order = new Varien_Object(['increment_id' => '100000001', 'email_customer_note' => self::TEXT, 'customer_name' => 'Tom']);

        // template, variable as listed in the template's variables, variables
        yield 'new account' => ['customer_create_account_email_template', 'htmlescape var=$customer.email', ['customer' => $customer]];
        yield 'new account confirmation' => ['customer_create_account_email_confirmation_template', 'htmlescape var=$customer.email', ['customer' => $customer]];
        yield 'new account, password link' => ['customer_password_link_account_new_email_template', 'htmlescape var=$customer.email', ['customer' => $customer]];
        yield 'password or email changed' => ['customer_changed_account_password_or_email_template', 'htmlescape var=$customer.email', ['customer' => $customer]];
        yield 'product alert cron error' => ['catalog_productalert_cron_error_email_template', 'htmlescape var=$warnings', ['warnings' => self::TEXT]];
        yield 'price alert' => ['catalog_productalert_email_price_template', 'htmlescape var=$customerName', ['customerName' => self::TEXT]];
        yield 'stock alert' => ['catalog_productalert_email_stock_template', 'htmlescape var=$customerName', ['customerName' => self::TEXT]];
        yield 'new order' => ['sales_email_order_template', 'htmlescape var=$order.getEmailCustomerNote()', ['order' => $order]];
        yield 'new order, guest' => ['sales_email_order_guest_template', 'htmlescape var=$order.getEmailCustomerNote()', ['order' => $order]];
    }

    /**
     * @param array<string, mixed> $variables
     */
    #[DataProvider('provideTemplates')]
    public function testCustomerTextIsEscapedOnce(string $templateId, string $variable, array $variables): void
    {
        $template = Mage::getModel('core/email_template');
        self::assertInstanceOf(Mage_Core_Model_Email_Template::class, $template);
        $template->loadDefault($templateId, 'en_US');

        $body = (string) $template->getProcessedTemplate($variables + ['store' => Mage::app()->getStore()]);

        self::assertMatchesRegularExpression(self::ESCAPED, $body);
        self::assertStringNotContainsString('<a href="https://attacker', $body);
        self::assertStringNotContainsString('&amp;lt;', $body);

        // The variables offered when an administrator edits a copy of the template
        self::assertContains('{{' . $variable . '}}', array_column($template->getVariablesOptionArray(), 'value'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideSalesCommentTemplates(): iterable
    {
        foreach (['order', 'invoice', 'shipment', 'creditmemo'] as $entity) {
            if ($entity !== 'order') {
                yield "new $entity" => ["sales_email_{$entity}_template"];
                yield "new $entity, guest" => ["sales_email_{$entity}_guest_template"];
            }

            yield "$entity update" => ["sales_email_{$entity}_comment_template"];
            yield "$entity update, guest" => ["sales_email_{$entity}_comment_guest_template"];
        }
    }

    #[DataProvider('provideSalesCommentTemplates')]
    public function testSalesCommentIsEscapedKeepingSimpleFormatting(string $templateId): void
    {
        $template = Mage::getModel('core/email_template');
        self::assertInstanceOf(Mage_Core_Model_Email_Template::class, $template);
        $template->loadDefault($templateId, 'en_US');

        // The new shipment email prints the tracking numbers with {{block type='core/template'}}. Without this, the
        // allow-list is read from the database, and the whole email comes out empty when there is none.
        $allowedBlocks = (new ReflectionClass(Mage_Admin_Helper_Block::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Mage_Admin_Helper_Block::class, '_allowedTypes'))->setValue($allowedBlocks, ['core/template' => 1]);
        $previousHelper = Mage::registry(self::BLOCK_HELPER_KEY);
        Mage::unregister(self::BLOCK_HELPER_KEY);
        Mage::register(self::BLOCK_HELPER_KEY, $allowedBlocks);

        try {
            $document = new Varien_Object(['increment_id' => '100000001', 'all_items' => []]);
            $body = (string) $template->getProcessedTemplate([
                'order' => new Varien_Object(['increment_id' => '100000001', 'customer_name' => 'Tom']),
                'invoice' => $document,
                'shipment' => $document,
                'creditmemo' => $document,
                'comment' => self::COMMENT,
                'store' => Mage::app()->getStore(),
            ]);
        } finally {
            Mage::unregister(self::BLOCK_HELPER_KEY);
            if ($previousHelper !== null) {
                Mage::register(self::BLOCK_HELPER_KEY, $previousHelper);
            }
        }

        self::assertMatchesRegularExpression(self::COMMENT_ESCAPED, $body);
        self::assertStringNotContainsString('<img src=x', $body);
        self::assertStringNotContainsString('<a href="https://attacker', $body);
        self::assertStringNotContainsString('&amp;lt;', $body);

        // The variables offered when an administrator edits a copy of the template
        self::assertContains(
            '{{htmlescape var=$comment allowed_tags=b,br,strong,i,u}}',
            array_column($template->getVariablesOptionArray(), 'value'),
        );
    }
}
