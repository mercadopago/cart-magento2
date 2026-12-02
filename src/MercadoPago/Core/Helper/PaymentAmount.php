<?php

namespace MercadoPago\Core\Helper;

class PaymentAmount
{
    /**
     * Accepted difference between two amounts already rounded to the site precision
     */
    const EPSILON = 0.01;

    /**
     * Amount of a payment for the order: transaction_amount plus shipping.
     * Payments API returns shipping_amount; merchant order payment entries return shipping_cost.
     * Installment interest and coupons are not part of this amount.
     *
     * @param  array $payment
     * @return float
     */
    public static function getPaidAmount($payment)
    {
        $amount = isset($payment['transaction_amount']) ? (float) $payment['transaction_amount'] : 0;

        if (isset($payment['shipping_amount'])) {
            $amount += (float) $payment['shipping_amount'];
        } elseif (isset($payment['shipping_cost'])) {
            $amount += (float) $payment['shipping_cost'];
        }

        return $amount;
    }//end getPaidAmount()


    /**
     * @param  array $payments
     * @return float sum of getPaidAmount() of the approved payments
     */
    public static function getApprovedPaidAmount($payments)
    {
        $amount = 0;
        foreach ($payments as $payment) {
            if (isset($payment['status']) && $payment['status'] === 'approved') {
                $amount += self::getPaidAmount($payment);
            }
        }

        return $amount;
    }//end getApprovedPaidAmount()


    /**
     * @param  float $expected amount rounded to the site precision
     * @param  float $paid
     * @return boolean
     */
    public static function covers($expected, $paid)
    {
        return round($expected - $paid, 2) <= self::EPSILON;
    }//end covers()


}//end class
