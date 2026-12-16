<?php

namespace MercadoPago\Core\Model\System\Config\Source;

/**
 * Class Category
 *
 * @package MercadoPago\Core\Model\System\Config\Source
 */
class Category implements \Magento\Framework\Option\ArrayInterface
{
    /**
     * @var \MercadoPago\Core\Helper\Data
     */
    protected $coreHelper;
    /**
     * @var \Magento\Framework\App\Config\ScopeConfigInterface
     */
    protected $scopeConfig;

    /**
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \MercadoPago\Core\Helper\Data $coreHelper
     */
    public function __construct(
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig,
        \MercadoPago\Core\Helper\Data $coreHelper
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->coreHelper = $coreHelper;
    }

    /**
     * Return key sorted shop item categories
     * @return array
     */
    public function toOptionArray()
    {
        $response = [
            ['id' => 'art', 'description' => 'Collectibles & Art'],
            ['id' => 'baby', 'description' => 'Toys for Baby, Stroller, Stroller Accessories, Car Safety Seats'],
            ['id' => 'coupons', 'description' => 'Coupons'],
            ['id' => 'donations', 'description' => 'Donations'],
            ['id' => 'computing', 'description' => 'Computers & Tablets'],
            ['id' => 'cameras', 'description' => 'Cameras & Photography'],
            ['id' => 'video_games', 'description' => 'Video Games & Consoles'],
            ['id' => 'television', 'description' => 'LCD, LED, Smart TV, Plasmas, TVs'],
            [
                'id' => 'car_electronics',
                'description' => 'Car Audio, Car Alarm Systems & Security, Car DVRs, Car Video Players, Car PC',
            ],
            ['id' => 'electronics', 'description' => 'Audio & Surveillance, Video & GPS, Others'],
            ['id' => 'automotive', 'description' => 'Parts & Accessories'],
            [
                'id' => 'entertainment',
                'description' => 'Music, Movies & Series, Books, Magazines & Comics, Board Games & Toys',
            ],
            [
                'id' => 'fashion',
                'description' => "Men's, Women's, Kids & baby, Handbags & Accessories,"
                    . " Health & Beauty, Shoes, Jewelry & Watches",
            ],
            ['id' => 'games', 'description' => 'Online Games & Credits'],
            ['id' => 'home', 'description' => 'Home appliances. Home & Garden'],
            ['id' => 'musical', 'description' => 'Instruments & Gear'],
            ['id' => 'phones', 'description' => 'Cell Phones & Accessories'],
            ['id' => 'services', 'description' => 'General services'],
            ['id' => 'learnings', 'description' => 'Trainings, Conferences, Workshops'],
            [
                'id' => 'tickets',
                'description' => 'Tickets for Concerts, Sports, Arts, Theater, Family,'
                    . ' Excursions tickets, Events & more',
            ],
            ['id' => 'travels', 'description' => 'Plane tickets, Hotel vouchers, Travel vouchers'],
            [
                'id' => 'virtual_goods',
                'description' => 'E-books, Music Files, Software, Digital Images, PDF Files and any item'
                    . ' which can be electronically stored in a file, Mobile Recharge, DTH Recharge'
                    . ' and any Online Recharge',
            ],
            ['id' => 'others', 'description' => 'Other categories'],
        ];

        $cat = [];
        $count = 0;
        foreach ($response as $v) {
            //force category others first
            if ($v['id'] == "others") {
                $cat[0] = ['value' => $v['id'], 'label' => __($v['description'])];
            } else {
                $count++;
                $cat[$count] = ['value' => $v['id'], 'label' => __($v['description'])];
            }
        };

        //force order by key
        ksort($cat);

        $this->coreHelper->log("Category:: Displayed", 'mercadopago', $cat);
        return $cat;
    }
}
