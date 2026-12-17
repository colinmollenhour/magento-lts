<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Checkout\Model\Type;

use Mage_Customer_Model_Address;
use Override;

/**
 * Address book entry 5 of customer 7, without a database
 */
final class OnepagePersistentQuoteTestAddressFixture extends Mage_Customer_Model_Address
{
    public const ADDRESS_ID = 5;

    public const CUSTOMER_ID = 7;

    #[Override]
    public function load($id, $field = null)
    {
        $this->setIdFieldName('entity_id');
        if ((int) $id === self::ADDRESS_ID) {
            $this->setData([
                'entity_id'   => self::ADDRESS_ID,
                'parent_id'   => self::CUSTOMER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'firstname'   => 'Jane',
                'lastname'    => 'Owner',
                'street'      => '1 Private Road',
                'telephone'   => '555-0100',
                'email'       => 'owner@example.com',
            ]);
        }

        return $this;
    }
}
