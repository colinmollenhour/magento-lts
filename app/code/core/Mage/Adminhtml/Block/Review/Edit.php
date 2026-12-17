<?php

/**
 * @copyright  For copyright and license information, read the COPYING.txt file.
 * @link       /COPYING.txt
 * @license    Open Software License (OSL 3.0)
 * @package    Mage_Adminhtml
 */

/**
 * Review edit form
 *
 * @package    Mage_Adminhtml
 */
class Mage_Adminhtml_Block_Review_Edit extends Mage_Adminhtml_Block_Widget_Form_Container
{
    public function __construct()
    {
        parent::__construct();

        $this->_objectId = 'id';
        $this->_controller = 'review';

        $this->_updateButton(self::BUTTON_TYPE_SAVE, 'label', Mage::helper('review')->__('Save Review'));
        $this->_updateButton(self::BUTTON_TYPE_SAVE, 'id', 'save_button');
        $this->_updateButton(self::BUTTON_TYPE_DELETE, 'label', Mage::helper('review')->__('Delete Review'));

        // The editor opens without a secret key, and the URLs below are signed for the current admin session.
        // Only pass on ids, so request values cannot add route parameters to the signed URLs.
        $productId = (int) $this->getRequest()->getParam('productId');
        if ($productId > 0) {
            $this->_updateButton(
                self::BUTTON_TYPE_BACK,
                'onclick',
                Mage::helper('core/js')->getSetLocationJs(
                    $this->getUrl('*/catalog_product/edit', ['id' => $productId]),
                ),
            );
        }

        $customerId = (int) $this->getRequest()->getParam('customerId');
        if ($customerId > 0) {
            $this->_updateButton(
                self::BUTTON_TYPE_BACK,
                'onclick',
                Mage::helper('core/js')->getSetLocationJs(
                    $this->getUrl('*/customer/edit', ['id' => $customerId]),
                ),
            );
        }

        if ($this->getRequest()->getParam('ret', false) == 'pending') {
            $this->_updateButton(
                self::BUTTON_TYPE_BACK,
                'onclick',
                Mage::helper('core/js')->getSetLocationJs($this->getUrl('*/*/pending')),
            );
            $this->_updateButton(
                self::BUTTON_TYPE_DELETE,
                'onclick',
                Mage::helper('core/js')->getDeleteConfirmJs(
                    $this->getUrl(
                        '*/*/delete',
                        [
                            $this->_objectId => $this->_getReviewId(),
                            'ret'           => 'pending',
                        ],
                    ),
                ),
            );
            Mage::register('ret', 'pending');
        }

        if ($this->getRequest()->getParam($this->_objectId)) {
            $reviewData = Mage::getModel('review/review')
                ->load($this->_getReviewId());
            Mage::register('review_data', $reviewData);
        }

        $this->_formInitScripts[] = '
            var review = {
                updateRating: function() {
                        elements = [
                            $("select_stores"),
                            $("rating_detail").getElementsBySelector("input[type=\'radio\']")
                        ].flatten();
                        $(\'save_button\').disabled = true;
                        new Ajax.Updater(
                            "rating_detail",
                            "' . $this->getUrl('*/*/ratingItems', ['_current' => true]) . '",
                            {
                                parameters:Form.serializeElements(elements),
                                evalScripts:true,
                                onComplete:function(){ $(\'save_button\').disabled = false; }
                            }
                        );
                    }
           }
           Event.observe(window, \'load\', function(){
                 Event.observe($("select_stores"), \'change\', review.updateRating);
           });
        ';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function getDeleteUrl()
    {
        return $this->getUrl('*/*/delete', [
            $this->_objectId => $this->_getReviewId(),
            Mage_Core_Model_Url::FORM_KEY => $this->getFormKey(),
        ]);
    }

    /**
     * The id of the review being edited, as an integer
     */
    protected function _getReviewId(): int
    {
        return (int) $this->getRequest()->getParam($this->_objectId);
    }

    /**
     * @return string
     */
    #[Override]
    public function getHeaderText()
    {
        if (Mage::registry('review_data') && Mage::registry('review_data')->getId()) {
            return Mage::helper('review')->__("Edit Review '%s'", $this->escapeHtml(Mage::registry('review_data')->getTitle()));
        }

        return Mage::helper('review')->__('New Review');
    }
}
