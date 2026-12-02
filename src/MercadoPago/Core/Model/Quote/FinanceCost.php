<?php

namespace MercadoPago\Core\Model\Quote;

/**
 * Class FinanceCost
 *
 * @package MercadoPago\Core\Model\Quote
 */
class FinanceCost extends \Magento\Quote\Model\Quote\Address\Total\AbstractTotal
{
    /**
     * FinanceCost constructor.
     */
    public function __construct()
    {
        $this->setCode('finance_cost');
    }

    /**
     * Collect address finance cost amount
     *
     * The finance cost is kept at zero on the quote address. The amount charged by
     * Mercado Pago is taken from the payment response.
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Api\Data\ShippingAssignmentInterface $shippingAssignment
     * @param \Magento\Quote\Model\Quote\Address\Total $total
     *
     * @return $this
     */
    public function collect(
        \Magento\Quote\Model\Quote $quote,
        \Magento\Quote\Api\Data\ShippingAssignmentInterface $shippingAssignment,
        \Magento\Quote\Model\Quote\Address\Total $total
    ) {
        parent::collect($quote, $shippingAssignment, $total);

        $address = $shippingAssignment->getShipping()->getAddress();
        $address->setFinanceCostAmount(0);
        $address->setBaseFinanceCostAmount(0);

        $total->setFinanceCostAmount(0);
        $total->setBaseFinanceCostAmount(0);
        $total->setTotalAmount($this->getCode(), 0);
        $total->setBaseTotalAmount($this->getCode(), 0);

        return $this;
    }

    /**
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address\Total $total
     *
     * @return array|null
     */
    public function fetch(\Magento\Quote\Model\Quote $quote, \Magento\Quote\Model\Quote\Address\Total $total)
    {
        $result = null;
        $amount = $total->getFinanceCostAmount();

        $result = [
            'code' => $this->getCode(),
            'title' => __('Financing Cost'),
            'value' => $amount
        ];

        return $result;
    }
}
