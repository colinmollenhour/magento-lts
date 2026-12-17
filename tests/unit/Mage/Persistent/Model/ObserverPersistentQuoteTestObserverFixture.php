<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Persistent\Model;

use Mage_Persistent_Helper_Session;
use Mage_Persistent_Model_Observer;
use Override;

/**
 * Persistent observer with a given persistent session helper
 */
final class ObserverPersistentQuoteTestObserverFixture extends Mage_Persistent_Model_Observer
{
    public function __construct(private readonly Mage_Persistent_Helper_Session $helper) {}

    #[Override]
    protected function _getPersistentHelper()
    {
        return $this->helper;
    }
}
