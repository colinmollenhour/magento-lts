<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Traits\DataProvider\Mage\Adminhtml\Model\Sales\Order;

use Generator;

trait CreateTrait
{
    /**
     * Quote fields the order comment must not set: record ids, store, customer, totals and state.
     *
     * @return Generator<string, array{string, mixed}>
     */
    public static function provideUnofferedCommentKeys(): Generator
    {
        yield 'quote id' => ['entity_id', '545'];
        yield 'store' => ['store_id', '2'];
        yield 'customer' => ['customer_id', '82'];
        yield 'guest flag' => ['customer_is_guest', '0'];
        yield 'active flag' => ['is_active', '1'];
        yield 'grand total' => ['grand_total', '0.01'];
        yield 'currency rate' => ['base_to_quote_rate', '100'];
        yield 'remote ip' => ['remote_ip', '127.0.0.1'];
        yield 'reserved order id' => ['reserved_order_id', '100000001'];
        yield 'gift message' => ['gift_message_id', '99'];
    }

    /**
     * Address fields a posted address must not set: record ids, links and totals.
     *
     * @return Generator<string, array{string, mixed}>
     */
    public static function provideUnofferedAddressKeys(): Generator
    {
        yield 'address id' => ['address_id', '2522'];
        yield 'quote id' => ['quote_id', '649'];
        yield 'customer id' => ['customer_id', '135'];
        yield 'grand total' => ['grand_total', '0.01'];
        yield 'shipping amount' => ['shipping_amount', '0'];
        yield 'shipping method' => ['shipping_method', 'freeshipping_freeshipping'];
        yield 'gift message' => ['gift_message_id', '99'];
    }

    /**
     * Payment fields the posted payment data must not set (Mage_Payment_Model_Method_Abstract::INTERNAL_INFO_KEYS).
     *
     * @return Generator<string, array{string, mixed}>
     */
    public static function provideInternalPaymentKeys(): Generator
    {
        yield 'payment id' => ['payment_id', '809'];
        yield 'quote payment id' => ['quote_payment_id', '809'];
        yield 'additional information' => ['additional_information', ['token' => 'EC-1']];
        yield 'additional data' => ['additional_data', 'x'];
        yield 'transaction id' => ['last_trans_id', 'T-1'];
        yield 'amount paid' => ['amount_paid', '100'];
    }
}
