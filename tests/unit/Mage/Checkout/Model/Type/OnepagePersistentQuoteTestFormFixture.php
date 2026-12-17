<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    OpenMage_Tests
 */

declare(strict_types=1);

namespace OpenMage\Tests\Unit\Mage\Checkout\Model\Type;

use Mage_Customer_Model_Form;
use Override;
use Zend_Controller_Request_Http;

/**
 * Customer form without EAV attributes, so it needs no database
 */
final class OnepagePersistentQuoteTestFormFixture extends Mage_Customer_Model_Form
{
    #[Override]
    public function setEntityType($entityType)
    {
        return $this;
    }

    #[Override]
    public function getAttributes()
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function extractData(Zend_Controller_Request_Http $request, $scope = null, $scopeOnly = true)
    {
        return [];
    }

    /**
     * @param  array<mixed> $data
     * @return true
     */
    #[Override]
    public function validateData(array $data)
    {
        return true;
    }

    /**
     * @param array<mixed> $data
     */
    #[Override]
    public function compactData(array $data)
    {
        return $this;
    }
}
