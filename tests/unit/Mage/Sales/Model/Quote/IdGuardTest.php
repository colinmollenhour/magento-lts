<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Sales\Model\Quote;

use Mage_Core_Exception;
use Mage_Core_Model_Abstract;
use Mage_Sales_Model_Quote;
use Mage_Sales_Model_Quote_Address;
use OpenMage\Tests\Unit\OpenMageTest;
use OpenMage\Tests\Unit\Traits\DataProvider\Mage\Sales\Model\Quote\IdGuardTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

/**
 * A quote, quote address or quote payment cannot be saved under another row's id once it is bound to its own row.
 */
final class IdGuardTest extends OpenMageTest
{
    use IdGuardTrait;

    /**
     * @param class-string<Mage_Core_Model_Abstract> $class
     * @group Model
     */
    #[DataProvider('provideIdChanges')]
    public function testSaveIsRefusedOnlyForAnotherRowsId(string $class, mixed $loadedId, mixed $savedId, bool $refused): void
    {
        $model = new $class();
        if ($loadedId !== null) {
            $model->setOrigData($model->getIdFieldName(), $loadedId);
        }

        $model->setId($savedId);

        if ($refused) {
            $this->expectException(Mage_Core_Exception::class);
        }

        (new ReflectionMethod($model, '_validateIdUnchanged'))->invoke($model);
        self::assertFalse($refused);
    }

    /**
     * The check runs before the save does anything else.
     *
     * @param class-string<Mage_Core_Model_Abstract> $class
     * @group Model
     */
    #[DataProvider('provideQuoteModels')]
    public function testBeforeSaveRefusesAnotherRowsId(string $class): void
    {
        $model = new $class();
        $model->setOrigData($model->getIdFieldName(), '5');
        $model->setId('6');

        $this->expectException(Mage_Core_Exception::class);
        $this->expectExceptionMessageMatches('/cannot be saved under the ID of another/');
        (new ReflectionMethod($model, '_beforeSave'))->invoke($model);
    }

    /**
     * A new object is bound to the row it was saved to.
     *
     * @param class-string<Mage_Core_Model_Abstract> $class
     * @group Model
     */
    #[DataProvider('provideQuoteModels')]
    public function testAfterSaveBindsNewObjectToItsRow(string $class): void
    {
        $model = new $class();
        $model->setId('7');
        (new ReflectionMethod($model, '_afterSave'))->invoke($model);

        self::assertSame('7', $model->getOrigData($model->getIdFieldName()));
    }

    /**
     * Setting the quote's address copies the address data, not the other address's id or quote.
     *
     * @group Model
     */
    public function testSetAddressKeepsTheQuotesOwnAddressRows(): void
    {
        $billing = new Mage_Sales_Model_Quote_Address();
        $billing->setData(['address_id' => '10', 'quote_id' => '680', 'address_type' => 'billing'])->setOrigData();
        $shipping = new Mage_Sales_Model_Quote_Address();
        $shipping->setData(['address_id' => '11', 'quote_id' => '680', 'address_type' => 'shipping'])->setOrigData();

        $quote = $this->getMockBuilder(Mage_Sales_Model_Quote::class)
            ->onlyMethods(['getBillingAddress', 'getShippingAddress'])
            ->getMock();
        $quote->method('getBillingAddress')->willReturn($billing);
        $quote->method('getShippingAddress')->willReturn($shipping);

        $other = new Mage_Sales_Model_Quote_Address();
        $other->setData(['address_id' => '2522', 'quote_id' => '649', 'city' => 'Springfield']);

        $quote->setBillingAddress($other);
        $quote->setShippingAddress($other);

        foreach ([[$billing, '10'], [$shipping, '11']] as [$address, $id]) {
            self::assertSame($id, $address->getId());
            self::assertSame('680', $address->getQuoteId());
            self::assertSame('Springfield', $address->getCity());
        }
    }
}
