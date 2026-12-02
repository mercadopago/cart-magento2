<?php

namespace MercadoPago\Core\Observer;

use Magento\Framework\Event\Observer as EventObserver;
use Magento\Framework\Event\ObserverInterface;

class AddMpSubtotalsToOrderObserver implements ObserverInterface
{

    /**
     * Add subtotals to order data
     *
     * @param EventObserver $observer
     * @return $this
     */
    public function execute(EventObserver $observer)
    {
        $order = $observer->getOrder();
        $quote = $observer->getQuote();


        $financeCost = (float) $quote->getShippingAddress()->getFinanceCostAmount();
        $baseFinanceCost = (float) $quote->getShippingAddress()->getBaseFinanceCostAmount();

        // Only positive finance cost values are copied to the order
        if ($financeCost > 0 && $baseFinanceCost > 0) {
            $order->setFinanceCostAmount($financeCost);
            $order->setBaseFinanceCostAmount($baseFinanceCost);
        } else {
            $order->setFinanceCostAmount(0);
            $order->setBaseFinanceCostAmount(0);
        }

        if ($order->getPayment()->getMethod() == "mercadopago_standard") {
            $order->setFinanceCostAmount(0);
            $order->setBaseFinanceCostAmount(0);
        }

        return $this;
    }
}
