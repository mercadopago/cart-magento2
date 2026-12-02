<?php

namespace MercadoPago\Test\Unit\Model\Preference;

use Magento\Catalog\Helper\Image;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\UrlInterface;
use Magento\Payment\Model\Method\Logger;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Payment as QuotePayment;
use Magento\Quote\Model\QuoteManagement;
use Magento\Quote\Model\QuoteRepository;
use Magento\Sales\Model\Order;
use MercadoPago\Core\Block\Adminhtml\System\Config\Version;
use MercadoPago\Core\Helper\ConfigData;
use MercadoPago\Core\Helper\Data;
use MercadoPago\Core\Lib\Api;
use MercadoPago\Core\Logger\Logger as MpLogger;
use MercadoPago\Core\Model\Notifications\Topics\Payment;
use MercadoPago\Core\Model\Preference\Basic;
use MercadoPago\Core\Model\Preference\Wallet;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class WalletTest extends TestCase
{
    const QUOTE_ID = 10;

    /**
     * @var Wallet
     */
    private $wallet;

    /**
     * @var MockObject
     */
    private $apiMock;

    /**
     * @var MockObject
     */
    private $quoteRepositoryMock;

    /**
     * @var MockObject
     */
    private $quoteManagementMock;

    /**
     * @var MockObject
     */
    private $orderMock;

    /**
     * @var MockObject
     */
    private $scopeConfigMock;

    /**
     * @var MockObject
     */
    private $paymentNotificationMock;

    /**
     * @var MockObject
     */
    private $mpLoggerMock;

    /**
     * @var array
     */
    private $config = [];

    /**
     * @var array payment API responses by payment id
     */
    private $payments = [];

    /**
     * @var MockObject
     */
    private $imageHelperMock;

    protected function setUp(): void
    {
        $this->config = [
            ConfigData::PATH_SITE_ID => 'mlb',
            ConfigData::PATH_PUBLIC_KEY => 'public-key',
            ConfigData::PATH_ACCESS_TOKEN => 'access-token',
            ConfigData::PATH_CUSTOM_ACTIVE => '1',
            ConfigData::PATH_CUSTOM_WALLET_BUTTON => '1',
        ];

        $this->scopeConfigMock = $this->getMockBuilder(ScopeConfigInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->scopeConfigMock->method('getValue')->willReturnCallback(function ($path) {
            return isset($this->config[$path]) ? $this->config[$path] : null;
        });
        $this->scopeConfigMock->method('isSetFlag')->willReturnCallback(function ($path) {
            return !empty($this->config[$path]);
        });

        $this->apiMock = $this->getMockBuilder(Api::class)
            ->disableOriginalConstructor()
            ->setMethods(['get', 'get_preference'])
            ->getMock();
        $this->apiMock->method('get_preference')->willReturn(['status' => 200, 'response' => ['id' => 'pref-1']]);
        $this->apiMock->method('get')->willReturnCallback(function ($uri) {
            $id = (int) substr($uri, strlen('/v1/payments/'));
            return isset($this->payments[$id]) ? ['status' => 200, 'response' => $this->payments[$id]] : ['status' => 404];
        });

        $this->mpLoggerMock = $this->getMockBuilder(MpLogger::class)
            ->disableOriginalConstructor()
            ->setMethods(['setName', 'error'])
            ->getMock();

        $helperDataMock = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->setMethods(['getApiInstance', 'log'])
            ->getMock();
        $helperDataMock->method('getApiInstance')->willReturn($this->apiMock);

        $this->quoteRepositoryMock = $this->getMockBuilder(QuoteRepository::class)
            ->disableOriginalConstructor()
            ->setMethods(['get'])
            ->getMock();

        $this->quoteManagementMock = $this->getMockBuilder(QuoteManagement::class)
            ->disableOriginalConstructor()
            ->setMethods(['placeOrder'])
            ->getMock();

        $this->orderMock = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->setMethods(['loadByIncrementId', 'loadByAttribute', 'getIncrementId'])
            ->getMock();

        $this->paymentNotificationMock = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->setMethods(['updateStatusOrderByPayment'])
            ->getMock();

        $this->imageHelperMock = $this->getMockBuilder(Image::class)
            ->disableOriginalConstructor()
            ->setMethods(['init', 'getUrl'])
            ->getMock();
        $this->imageHelperMock->method('init')->willReturnSelf();
        $this->imageHelperMock->method('getUrl')->willReturn('https://example.com/image.jpg');

        $this->wallet = new Wallet(
            $this->createMock(CheckoutSession::class),
            $this->createMock(CustomerSession::class),
            $this->createMock(Version::class),
            $this->createMock(ProductMetadataInterface::class),
            $this->imageHelperMock,
            $helperDataMock,
            $this->scopeConfigMock,
            $this->quoteRepositoryMock,
            $this->quoteManagementMock,
            $this->createMock(Basic::class),
            $this->createMock(UrlInterface::class),
            $this->paymentNotificationMock,
            $this->orderMock,
            $this->createMock(Logger::class),
            $this->mpLoggerMock
        );
    }

    /**
     * @param float $grandTotal
     * @param string $currency
     * @param array $itemsQty
     * @return MockObject
     */
    private function mockQuote($grandTotal, $currency = 'BRL', array $itemsQty = [1])
    {
        $quotePayment = $this->getMockBuilder(QuotePayment::class)
            ->disableOriginalConstructor()
            ->setMethods(['setAdditionalInformation', 'importData'])
            ->getMock();

        $items = [];
        foreach ($itemsQty as $qty) {
            $item = $this->getMockBuilder(Item::class)
                ->disableOriginalConstructor()
                ->setMethods(['getQty'])
                ->getMock();
            $item->method('getQty')->willReturn($qty);
            $items[] = $item;
        }

        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->setMethods(['getId', 'getGrandTotal', 'getQuoteCurrencyCode', 'getPayment', 'getAllVisibleItems', 'collectTotals'])
            ->getMock();
        $quote->method('getId')->willReturn(self::QUOTE_ID);
        $quote->method('getGrandTotal')->willReturn($grandTotal);
        $quote->method('getQuoteCurrencyCode')->willReturn($currency);
        $quote->method('getPayment')->willReturn($quotePayment);
        $quote->method('getAllVisibleItems')->willReturn($items);
        $quote->method('collectTotals')->willReturnSelf();

        $this->quoteRepositoryMock->method('get')->with(self::QUOTE_ID)->willReturn($quote);

        return $quote;
    }

    /**
     * @param float $transactionAmount
     * @param string $currency
     * @param int $id
     * @param array $extra
     * @return array
     */
    private function mockPayment($transactionAmount, $currency = 'BRL', $id = 123, array $extra = [])
    {
        $payment = array_merge([
            'id' => $id,
            'status' => 'approved',
            'external_reference' => '000000001',
            'transaction_amount' => $transactionAmount,
            'shipping_amount' => 0,
            'coupon_amount' => 0,
            'currency_id' => $currency,
            'transaction_details' => ['total_paid_amount' => $transactionAmount],
            'metadata' => ['quote_id' => self::QUOTE_ID],
        ], $extra);

        $this->payments[$id] = $payment;

        return $payment;
    }

    /**
     * @param array $payments
     * @return array
     */
    private function getMerchantOrder(array $payments = null)
    {
        return [
            'preference_id' => 'pref-1',
            'external_reference' => '000000001',
            'order_status' => 'paid',
            'payments' => $payments !== null ? $payments : [['id' => 123, 'status' => 'approved']],
        ];
    }

    private function expectNewOrder()
    {
        $this->orderMock->method('loadByIncrementId')->willReturn($this->orderMock);
        $this->orderMock->method('loadByAttribute')->willReturn($this->orderMock);
        $this->orderMock->method('getIncrementId')->willReturnOnConsecutiveCalls(null, '000000001', '000000001');
    }

    /**
     * @return array
     */
    public function refusedProvider()
    {
        return [
            'paid less' => ['MLB', 100.00, 60.00, []],
            'interest does not cover the quote' => [
                'MLB', 118.00, 100.00, ['transaction_details' => ['total_paid_amount' => 120.00], 'installments' => 12],
            ],
            'coupon does not cover the quote' => ['MLB', 100.00, 90.00, ['coupon_amount' => 10.00]],
            'integer site one unit less' => ['MCO', 8491.5, 8491, []],
            'other currency' => ['MLB', 100.00, 100.00, ['currency_id' => 'ARS']],
            'missing currency' => ['MLB', 100.00, 100.00, ['currency_id' => '']],
        ];
    }

    /**
     * @dataProvider refusedProvider
     * @param string $siteId
     * @param float $quoteTotal
     * @param float $transactionAmount
     * @param array $extra
     */
    public function testProcessNotificationRefusesPaymentThatDoesNotCoverQuote(
        $siteId,
        $quoteTotal,
        $transactionAmount,
        array $extra
    ) {
        $this->config[ConfigData::PATH_SITE_ID] = $siteId;
        $this->expectNewOrder();
        $this->mockQuote($quoteTotal);
        $this->mockPayment($transactionAmount, 'BRL', 123, $extra);

        $this->quoteManagementMock->expects($this->never())->method('placeOrder');
        $this->mpLoggerMock->expects($this->once())->method('error');
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The payment amount does not match the order total.');
        $this->expectExceptionCode(400);

        $this->wallet->processNotification($this->getMerchantOrder());
    }

    /**
     * @return array
     */
    public function acceptedProvider()
    {
        return [
            'same amount' => ['MLB', 100.00, 100.00, []],
            'paid more' => ['MLB', 100.00, 160.00, []],
            'installments interest' => [
                'MLB', 100.00, 100.00, ['transaction_details' => ['total_paid_amount' => 112.35], 'installments' => 6],
            ],
            'shipping in shipping_amount' => [
                'MLB', 120.00, 100.00, ['shipping_amount' => 20.00, 'transaction_details' => ['total_paid_amount' => 120.00]],
            ],
            'shipping as item' => ['MLB', 120.00, 120.00, ['shipping_amount' => 0]],
            'integer site' => ['MCO', 8491.5, 8492, []],
        ];
    }

    /**
     * @dataProvider acceptedProvider
     * @param string $siteId
     * @param float $quoteTotal
     * @param float $transactionAmount
     * @param array $extra
     */
    public function testProcessNotificationPlacesOrderWhenPaymentCoversQuote(
        $siteId,
        $quoteTotal,
        $transactionAmount,
        array $extra
    ) {
        $this->config[ConfigData::PATH_SITE_ID] = $siteId;
        $this->expectNewOrder();
        $this->mockQuote($quoteTotal);
        $this->mockPayment($transactionAmount, 'BRL', 123, $extra);

        $this->quoteManagementMock->expects($this->once())->method('placeOrder')->with(self::QUOTE_ID)->willReturn(1);
        $this->mpLoggerMock->expects($this->never())->method('error');

        $this->assertSame($this->orderMock, $this->wallet->processNotification($this->getMerchantOrder()));
    }

    public function testProcessNotificationValidatesTotalsCollectedBeforePlacingOrder()
    {
        $this->expectNewOrder();
        $quote = $this->mockQuote(100.00);
        $this->mockPayment(100.00);

        $calls = [];
        $quote->getPayment()->method('importData')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'importData';
        });
        $quote->expects($this->once())->method('collectTotals')->willReturnCallback(function () use (&$calls, $quote) {
            $calls[] = 'collectTotals';
            return $quote;
        });
        $this->quoteManagementMock->method('placeOrder')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'placeOrder';
            return 1;
        });

        $this->wallet->processNotification($this->getMerchantOrder());

        $this->assertSame(['importData', 'collectTotals', 'placeOrder'], $calls);
    }

    public function testProcessNotificationSumsApprovedPayments()
    {
        $this->expectNewOrder();
        $this->mockQuote(120.00);
        $this->mockPayment(60.00, 'BRL', 122, ['shipping_amount' => 10.00]);
        $this->mockPayment(70.00, 'BRL', 121, ['status' => 'rejected']);
        $this->mockPayment(40.00, 'BRL', 123, ['shipping_amount' => 10.00]);

        $this->quoteManagementMock->expects($this->once())->method('placeOrder')->willReturn(1);

        $this->wallet->processNotification($this->getMerchantOrder([
            ['id' => 122, 'status' => 'approved'],
            ['id' => 121, 'status' => 'rejected'],
            ['id' => 123, 'status' => 'approved'],
        ]));
    }

    public function testProcessNotificationUsesPaymentsLoadedByTheNotification()
    {
        $this->expectNewOrder();
        $this->mockQuote(120.00);
        $payments = [
            $this->mockPayment(60.00, 'BRL', 122, ['shipping_amount' => 10.00]),
            $this->mockPayment(70.00, 'BRL', 121, ['status' => 'rejected']),
            $this->mockPayment(40.00, 'BRL', 123, ['shipping_amount' => 10.00]),
        ];
        // Only the last payment can still be loaded from the API; the others were loaded by the notification
        unset($this->payments[122], $this->payments[121]);

        $this->quoteManagementMock->expects($this->once())->method('placeOrder')->willReturn(1);

        $this->assertSame($this->orderMock, $this->wallet->processNotification($this->getMerchantOrder([
            ['id' => 122, 'status' => 'approved'],
            ['id' => 121, 'status' => 'rejected'],
            ['id' => 123, 'status' => 'approved'],
        ]), $payments));
    }

    public function testProcessNotificationCompletesPartialPaymentList()
    {
        $this->expectNewOrder();
        $this->mockQuote(115.00);
        $first = $this->mockPayment(60.00, 'BRL', 122);
        $this->mockPayment(55.00, 'BRL', 123);

        $this->quoteManagementMock->expects($this->once())->method('placeOrder')->willReturn(1);

        // The notification list lacks the last payment; it is loaded and counted in the paid amount
        $this->assertSame($this->orderMock, $this->wallet->processNotification($this->getMerchantOrder([
            ['id' => 122, 'status' => 'approved'],
            ['id' => 123, 'status' => 'approved'],
        ]), [$first]));
    }

    public function testProcessNotificationIgnoresPaymentsOutsideTheMerchantOrder()
    {
        $this->expectNewOrder();
        $this->mockQuote(170.00);
        $payments = [
            $this->mockPayment(60.00, 'BRL', 122),
            $this->mockPayment(55.00, 'BRL', 123),
            $this->mockPayment(55.00, 'BRL', 999),
        ];

        $this->quoteManagementMock->expects($this->never())->method('placeOrder');
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The payment amount does not match the order total.');

        // Only the merchant order payments (115) count, not the unrelated 999
        $this->wallet->processNotification($this->getMerchantOrder([
            ['id' => 122, 'status' => 'approved'],
            ['id' => 123, 'status' => 'approved'],
        ]), $payments);
    }

    public function testProcessNotificationRefusesWhenLoadedPaymentsDoNotCoverQuote()
    {
        $this->expectNewOrder();
        $this->mockQuote(120.00);
        $payments = [
            $this->mockPayment(70.00, 'BRL', 122, ['status' => 'rejected']),
            $this->mockPayment(50.00, 'BRL', 123),
        ];
        $this->payments = [];

        $this->quoteManagementMock->expects($this->never())->method('placeOrder');
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The payment amount does not match the order total.');

        $this->wallet->processNotification($this->getMerchantOrder([
            ['id' => 122, 'status' => 'rejected'],
            ['id' => 123, 'status' => 'approved'],
        ]), $payments);
    }

    public function testProcessNotificationRefusesWhenApprovedPaymentsDoNotCoverQuote()
    {
        $this->expectNewOrder();
        $this->mockQuote(120.00);
        $this->mockPayment(70.00, 'BRL', 122, ['status' => 'rejected']);
        $this->mockPayment(50.00, 'BRL', 123);

        $this->quoteManagementMock->expects($this->never())->method('placeOrder');
        $this->expectException(\Exception::class);

        $this->wallet->processNotification($this->getMerchantOrder([
            ['id' => 122, 'status' => 'rejected'],
            ['id' => 123, 'status' => 'approved'],
        ]));
    }

    /**
     * @param int $sessionQuoteId
     * @param MockObject $quote
     * @return MockObject
     */
    private function mockSession($sessionQuoteId, $quote = null)
    {
        $session = $this->getMockBuilder(CheckoutSession::class)
            ->disableOriginalConstructor()
            ->setMethods(['getQuoteId', 'getQuote', 'setLastSuccessQuoteId', 'setLastQuoteId', 'setLastOrderId', 'setLastRealOrderId'])
            ->getMock();
        $session->method('getQuoteId')->willReturn($sessionQuoteId);
        $session->method('getQuote')->willReturn($quote);

        return $session;
    }

    public function testProcessSuccessRequestIgnoresPaymentFromAnotherQuote()
    {
        $this->expectNewOrder();
        $this->mockQuote(100.00);
        $this->mockPayment(100.00);

        $session = $this->mockSession(self::QUOTE_ID + 1);
        $session->expects($this->never())->method('setLastOrderId');
        $session->expects($this->never())->method('setLastRealOrderId');

        $this->quoteManagementMock->expects($this->never())->method('placeOrder');
        $this->paymentNotificationMock->expects($this->never())->method('updateStatusOrderByPayment');

        $this->assertSame(Wallet::SUCCESS_LEFT_TO_NOTIFICATION, $this->wallet->processSuccessRequest(123, $session));
    }

    public function testProcessSuccessRequestDoesNotPlaceOrderWhenPaymentDoesNotCoverQuote()
    {
        $this->expectNewOrder();
        $quote = $this->mockQuote(100.00);
        // e.g. the first of two payments
        $this->mockPayment(40.00);

        $session = $this->mockSession(self::QUOTE_ID, $quote);
        $session->expects($this->never())->method('setLastOrderId');

        $this->quoteManagementMock->expects($this->never())->method('placeOrder');
        $this->paymentNotificationMock->expects($this->never())->method('updateStatusOrderByPayment');

        $this->assertSame(Wallet::SUCCESS_PAYMENT_NOT_MATCHING_QUOTE, $this->wallet->processSuccessRequest(123, $session));
    }

    /**
     * @return array
     */
    public function notCreatingStatusProvider()
    {
        return [['rejected'], ['cancelled'], ['refunded'], ['charged_back'], ['in_mediation']];
    }

    /**
     * @dataProvider notCreatingStatusProvider
     * @param string $status
     */
    public function testProcessSuccessRequestDoesNotCreateOrderForStatus($status)
    {
        $this->expectNewOrder();
        $quote = $this->mockQuote(100.00);
        $this->mockPayment(100.00, 'BRL', 123, ['status' => $status]);

        $session = $this->mockSession(self::QUOTE_ID, $quote);
        $session->expects($this->never())->method('setLastOrderId');

        $this->quoteManagementMock->expects($this->never())->method('placeOrder');

        $this->assertSame(Wallet::SUCCESS_LEFT_TO_NOTIFICATION, $this->wallet->processSuccessRequest(123, $session));
    }

    /**
     * @return array
     */
    public function creatingStatusProvider()
    {
        return [['approved'], ['pending'], ['in_process'], ['authorized']];
    }

    /**
     * @dataProvider creatingStatusProvider
     * @param string $status
     */
    public function testProcessSuccessRequestCreatesOrderForStatus($status)
    {
        $this->expectNewOrder();
        $quote = $this->mockQuote(100.00);
        $this->mockPayment(100.00, 'BRL', 123, ['status' => $status]);

        $session = $this->mockSession(self::QUOTE_ID, $quote);

        $this->quoteManagementMock->expects($this->once())->method('placeOrder')->willReturn(1);

        $this->assertSame(Wallet::SUCCESS_ORDER_PLACED, $this->wallet->processSuccessRequest(123, $session));
    }

    public function testProcessSuccessRequestPlacesOrderForSessionQuote()
    {
        $this->expectNewOrder();
        $quote = $this->mockQuote(120.00);
        $this->mockPayment(100.00, 'BRL', 123, ['shipping_amount' => 20.00]);

        $session = $this->mockSession(self::QUOTE_ID, $quote);
        $session->expects($this->once())->method('setLastRealOrderId')->with('000000001');

        $this->quoteManagementMock->expects($this->once())->method('placeOrder')->willReturn(1);
        $this->paymentNotificationMock->expects($this->once())->method('updateStatusOrderByPayment');

        $this->assertSame(Wallet::SUCCESS_ORDER_PLACED, $this->wallet->processSuccessRequest(123, $session));
    }

    /**
     * @return array
     */
    public function walletConfigProvider()
    {
        return [
            'enabled' => ['1', '1', true],
            'wallet button disabled' => ['1', '0', false],
            'custom checkout disabled' => ['0', '1', false],
        ];
    }

    /**
     * @dataProvider walletConfigProvider
     * @param string $customActive
     * @param string $walletButton
     * @param bool $expected
     */
    public function testIsWalletButtonEnabled($customActive, $walletButton, $expected)
    {
        $this->config[ConfigData::PATH_CUSTOM_ACTIVE] = $customActive;
        $this->config[ConfigData::PATH_CUSTOM_WALLET_BUTTON] = $walletButton;

        $this->assertSame($expected, $this->wallet->isWalletButtonEnabled());
    }

    /**
     * @return array
     */
    public function preferenceItemsProvider()
    {
        return [
            'unit price with 4 decimals' => ['MLB', [[8.2645, 7]], 57.85, 57.85, 0, 2],
            'integer site' => ['MCO', [[1000.4, 3]], 3001.2, 3001.2, 0, 2],
            'decimal quantity' => ['MLB', [[10.00, 1.5]], 15.00, 15.00, 0, 2],
            'exact amount with shipping' => ['MLB', [[50.00, 2]], 100.00, 115.50, 15.50, 1],
            'shipping discount' => ['MLB', [[50.00, 2]], 100.00, 100.00, 20.00, 2],
        ];
    }

    /**
     * @dataProvider preferenceItemsProvider
     * @param string $siteId
     * @param array $quoteItems [price, qty]
     * @param float $subtotal
     * @param float $grandTotal
     * @param float $shipping
     * @param int $expectedItems
     */
    public function testPreferenceItemsAndShippingAddUpToGrandTotal(
        $siteId,
        array $quoteItems,
        $subtotal,
        $grandTotal,
        $shipping,
        $expectedItems
    ) {
        $items = [];
        foreach ($quoteItems as $quoteItem) {
            $product = $this->getMockBuilder(\Magento\Catalog\Model\Product::class)
                ->disableOriginalConstructor()
                ->setMethods(['getName'])
                ->getMock();
            $product->method('getName')->willReturn('Product');

            $item = $this->getMockBuilder(Item::class)
                ->disableOriginalConstructor()
                ->setMethods(['getSku', 'getProduct', 'getQty', 'getPrice'])
                ->getMock();
            $item->method('getSku')->willReturn('sku');
            $item->method('getProduct')->willReturn($product);
            $item->method('getPrice')->willReturn($quoteItem[0]);
            $item->method('getQty')->willReturn($quoteItem[1]);
            $items[] = $item;
        }

        $address = $this->getMockBuilder(\Magento\Quote\Model\Quote\Address::class)
            ->disableOriginalConstructor()
            ->setMethods(['getShippingAmount'])
            ->getMock();
        $address->method('getShippingAmount')->willReturn($shipping);

        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->setMethods(['getAllVisibleItems', 'getSubtotalWithDiscount', 'getBaseSubtotal', 'getGrandTotal', 'getShippingAddress'])
            ->getMock();
        $quote->method('getAllVisibleItems')->willReturn($items);
        $quote->method('getSubtotalWithDiscount')->willReturn($subtotal);
        $quote->method('getBaseSubtotal')->willReturn($subtotal);
        $quote->method('getGrandTotal')->willReturn($grandTotal);
        $quote->method('getShippingAddress')->willReturn($address);

        $method = new \ReflectionMethod(Wallet::class, 'getItems');
        $method->setAccessible(true);
        $preferenceItems = $method->invoke($this->wallet, $quote, $siteId);

        $total = \MercadoPago\Core\Helper\Round::roundWithSiteId($shipping, $siteId);
        foreach ($preferenceItems as $preferenceItem) {
            $total += $preferenceItem['unit_price'] * $preferenceItem['quantity'];
        }

        $this->assertCount($expectedItems, $preferenceItems);
        $this->assertEquals(
            \MercadoPago\Core\Helper\Round::roundWithSiteId($grandTotal, $siteId),
            round($total, 2)
        );
    }
}
