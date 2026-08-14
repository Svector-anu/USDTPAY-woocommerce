# USDT Payment Gateway for WooCommerce

[![WooCommerce](https://img.shields.io/badge/WooCommerce-5.0%2B-96588A?logo=woocommerce&logoColor=white)](https://woocommerce.com/)
[![WordPress](https://img.shields.io/badge/WordPress-5.0%2B-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![USDT](https://img.shields.io/badge/Payment-USDT-26A17B?logo=tether&logoColor=white)](https://tether.to/)
[![License](https://img.shields.io/badge/License-MIT-green.svg)](https://opensource.org/licenses/MIT)

> **Accept USDT payments on WooCommerce in 3 minutes**
>
> **Zero fund custody · Direct merchant settlement · Open source · Completely free**

**English** | [简体中文（默认）](README.md)

This open-source **WooCommerce USDT Payment Gateway** adds cryptocurrency checkout to WordPress stores. It helps an online store accept USDT, automatically confirm on-chain payments, and synchronize order status without building a Crypto Payment API or webhook integration from scratch.

This plugin is the WooCommerce integration for [USDT-Payment-Gateway](https://github.com/DigitalShieldOfficial/USDT-Payment-Gateway). **Payment creation, cashier, on-chain monitoring, and payment notification capabilities are powered by that repository.** The plugin connects WordPress / WooCommerce to the underlying gateway.

> [!IMPORTANT]
> This repository is the WooCommerce integration layer and must be used with [DigitalShieldOfficial/USDT-Payment-Gateway](https://github.com/DigitalShieldOfficial/USDT-Payment-Gateway). Deploy the underlying gateway and obtain your merchant credentials before installing this plugin.

## Why use it?

- **3-minute setup:** upload the plugin, enter two credentials, and copy one callback URL.
- **Zero fund custody:** the plugin stores no wallet private keys and never holds or transfers funds; settlement follows the merchant wallet configuration in the underlying gateway.
- **Verifiable security:** SDK-signed order requests, HMAC-SHA256 callback verification, and fully auditable source code.
- **Completely free:** MIT-licensed with no plugin fee, subscription, or transaction commission. Blockchain gas, hosting, and third-party infrastructure costs are excluded.
- **Automatic order updates:** payment callbacks update WooCommerce orders and record reconciliation details such as transaction hash, network, token, and received amount.
- **Both checkout experiences:** compatible with classic WooCommerce checkout and Checkout Blocks.

## Use cases

- WooCommerce stores that want to add a **USDT payment method**
- WordPress shops that need automatic payment confirmation and order updates
- Merchants looking for an open-source, non-custodial crypto payment gateway
- Stores selling digital downloads, one-time services, or physical products
- Projects that need to synchronize on-chain payment results through webhooks

This plugin handles WooCommerce product-order payments only. It does not provide deposits, token swaps, fiat on/off ramps, or wallet custody.

## Get started in 3 minutes

### Minute 1 — Prepare the payment gateway

Deploy and configure [USDT-Payment-Gateway](https://github.com/DigitalShieldOfficial/USDT-Payment-Gateway), then obtain:

- `Merchant No`
- `API Secret`

### Minute 2 — Install the plugin

Download this repository, make sure the `vendor/` directory is included, and upload the complete directory to:

```text
/wp-content/plugins/USDTPAY-woocommerce/
```

Open **Plugins** in WordPress and activate **DSPay for WooCommerce**.

When installing from source without `vendor/`, run this command in the plugin directory first:

```bash
composer install --no-dev --optimize-autoloader
```

### Minute 3 — Configure it

Go to:

```text
WooCommerce → Settings → Payments → DSPay
```

1. Check **Enable DSPay**.
2. Enter the `Merchant No` and `API Secret`.
3. Leave `Exchange Rate` at `1` by default. For example, `7` means 7 fiat units of order value equals 1 token.
4. Save the settings.
5. Copy the displayed `Callback URL` into the merchant callback configuration of the underlying gateway.
6. Place a small test order and confirm its WooCommerce status updates after payment.

Done. Customers can now choose DSPay at checkout and pay with USDT.

## Payment flow

```text
Customer places a WooCommerce order
                ↓
Plugin signs the request through the SDK and creates a payment
                ↓
Customer opens the DSPay cashier and pays from a wallet
                ↓
The underlying gateway monitors the chain and sends a signed callback
                ↓
Plugin verifies the callback and updates the WooCommerce order
```

Funds never pass through this plugin. It only submits order data, verifies payment notifications, and synchronizes order status.

## Features

- Redirected/embedded DSPay cashier
- Locally signed payment creation through the SDK
- HMAC-SHA256 callback verification
- Automatic paid, failed, cancelled, refunded, and pending status handling
- Duplicate callback status protection
- Automatic completion for fully virtual and downloadable orders
- On-chain transaction and settlement details in order notes
- Payment status polling on the waiting page
- Customer cancellation for unpaid orders
- WooCommerce logging
- One-click callback URL copy
- Classic checkout and WooCommerce Blocks support

## Requirements

- WordPress 5.0+
- WooCommerce 5.0+
- PHP 7.4+
- A deployed and reachable [USDT-Payment-Gateway](https://github.com/DigitalShieldOfficial/USDT-Payment-Gateway)
- A public HTTPS domain that can receive payment callbacks

## Configuration

| Setting | Description |
| --- | --- |
| Enable DSPay | Show or hide this payment method at checkout |
| Title | Payment method name shown to customers |
| Description | Payment instructions shown to customers |
| Merchant No | Merchant number issued by the underlying gateway |
| API Secret | Used to sign payment requests and verify callbacks; keep it private |
| Exchange Rate | `Token amount = Order amount ÷ Exchange Rate`; default is `1` |
| Callback URL | WordPress-generated notification endpoint to configure in the gateway |

## Security

- The API Secret stays in WooCommerce gateway settings and is never sent to the customer's browser.
- A callback must include `X-DSPay-Signature`; the plugin processes it only after successful verification.
- The plugin stores no seed phrase or wallet private key and does not custody merchant funds.
- Enable HTTPS for both WordPress and the underlying gateway, use a strong unique secret, and keep WordPress, WooCommerce, PHP, and server components updated.
- “Zero fund custody” describes the payment path of this plugin and a non-custodial deployment. It does not mean software or blockchain systems are risk-free; complete a security review and small-value test before production use.

## Troubleshooting

For payment or callback issues, go to:

```text
WooCommerce → Status → Logs
```

Select the `dspay-webhook` log and inspect the signature, order reference, callback status, and error details. Also verify that:

- the Callback URL is publicly reachable over HTTPS;
- the WordPress REST API is not blocked by a security plugin or firewall;
- the Merchant No and API Secret are correct and belong to the same merchant;
- after changing permalink settings, you saved **Settings → Permalinks** once;
- the server clock is accurate.

## Frequently asked questions

### Is this a WooCommerce USDT payment plugin?

Yes. It adds DSPay to the WooCommerce checkout. After a customer pays with USDT, a signed callback automatically updates the WooCommerce order.

### Must I store a wallet private key in WordPress?

No. The plugin settings contain only the Merchant No, API Secret, and exchange rate. The plugin neither reads nor stores wallet private keys. Wallet and on-chain monitoring settings belong to the underlying gateway.

### Do funds pass through the plugin developer's account?

No. This plugin creates no custodial account, holds no funds, and takes no part in settlement. The actual payment path depends on the merchant's underlying gateway deployment and wallet configuration.

### Is the plugin really free?

The plugin is MIT-licensed and charges no plugin fee, subscription, or transaction commission. You remain responsible for hosting, domains, networking, and blockchain gas costs.

### Which USDT networks are supported?

The plugin itself is network-agnostic: it creates orders and receives payment results. Available networks and tokens depend on the configuration and version of your [USDT-Payment-Gateway](https://github.com/DigitalShieldOfficial/USDT-Payment-Gateway) deployment.

### Does it support WooCommerce Checkout Blocks?

Yes. The project integrates with both classic WooCommerce checkout and block-based Checkout Blocks.

### Why did the order not update after payment?

First inspect `WooCommerce → Status → Logs → dspay-webhook`. Confirm that the Callback URL is publicly reachable, the API Secret matches, and no firewall blocks the WordPress REST API.

## Project structure

```text
├── dspay-woocommerce.php       # Entry point, callback API, waiting page, and AJAX
├── src/Gateway.php             # WooCommerce payment gateway
├── src/PaymentStatus.php       # Payment status mapping
├── class-block.php             # WooCommerce Blocks integration
├── checkout.js                 # Blocks checkout payment method
├── templates/                  # Payment waiting page
├── assets/                     # Front-end and admin JS/CSS
├── languages/                  # Translation template
└── composer.json               # PHP SDK dependency
```

## Underlying project

To be explicit: **the underlying payment capabilities used by this WooCommerce plugin come from:**

### [DigitalShieldOfficial/USDT-Payment-Gateway](https://github.com/DigitalShieldOfficial/USDT-Payment-Gateway)

Visit that repository to deploy the payment service, configure collection wallets, understand on-chain monitoring, or extend the payment API. This repository provides the WooCommerce integration only.

## License

[MIT](https://opensource.org/licenses/MIT)

