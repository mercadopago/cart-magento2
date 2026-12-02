<?php

namespace MercadoPago\Test\Unit\Helper;

use MercadoPago\Core\Helper\PaymentAmount;
use PHPUnit\Framework\TestCase;

class PaymentAmountTest extends TestCase
{
    public function testGetPaidAmountUsesTransactionAndShippingAmount()
    {
        $payment = [
            'transaction_amount' => 100.00,
            'shipping_amount' => 20.00,
            'coupon_amount' => 10.00,
            'transaction_details' => ['total_paid_amount' => 135.00],
        ];

        $this->assertEquals(120.00, PaymentAmount::getPaidAmount($payment));
    }

    public function testGetPaidAmountUsesMerchantOrderShippingCost()
    {
        $this->assertEquals(115.00, PaymentAmount::getPaidAmount(['transaction_amount' => 100.00, 'shipping_cost' => 15.00]));
    }

    public function testGetApprovedPaidAmountSumsApprovedPayments()
    {
        $payments = [
            ['status' => 'approved', 'transaction_amount' => 60.00, 'shipping_amount' => 10.00],
            ['status' => 'rejected', 'transaction_amount' => 70.00, 'shipping_amount' => 0],
            ['status' => 'approved', 'transaction_amount' => 40.00, 'shipping_amount' => 10.00],
        ];

        $this->assertEquals(120.00, PaymentAmount::getApprovedPaidAmount($payments));
    }

    /**
     * @return array
     */
    public function coversProvider()
    {
        return [
            'equal' => [100.00, 100.00, true],
            'one cent less' => [100.00, 99.99, true],
            'two cents less' => [100.00, 99.98, false],
            'more' => [100.00, 150.00, true],
            'integer one unit less' => [8492, 8491, false],
        ];
    }

    /**
     * @dataProvider coversProvider
     * @param float $expected
     * @param float $paid
     * @param bool $result
     */
    public function testCovers($expected, $paid, $result)
    {
        $this->assertSame($result, PaymentAmount::covers($expected, $paid));
    }
}
