# FalconMedia_AgenticCheckout

Lets AI assistants place orders in your Magento 2 or Mage-OS store. The assistant opens a checkout, passes on the address and delivery choice, and completes it. Magento receives a normal order and the buyer gets a link to pay.

**[Read the documentation on docs.falconmedia.nl](https://docs.falconmedia.nl/modules/magento2-agentic-checkout/)**

![Order overview in the Magento admin with the Agentic Checkout column](docs/images/order-grid.png)

- Your store stays in charge of products, prices, stock, shipping and payment.
- Orders go through the normal Magento cart and order services.
- The order overview shows which AI provider placed an order.
- Requests are signed and limited per client. The module is off by default.
- Native Magento tables are not altered.

Technically this is the merchant side of the OpenAI Agentic Commerce Protocol (ACP) Agentic Checkout API, spec version `2026-01-16`. Requires PHP 8.2 or higher.

## Supported payment providers

- [Mollie](https://github.com/falconmedia/magento2-agentic-checkout-mollie): `composer require falconmedia/magento2-agentic-checkout-mollie`
- [MultiSafepay](https://github.com/falconmedia/magento2-agentic-checkout-multisafepay): `composer require falconmedia/magento2-agentic-checkout-multisafepay`

## How it works

1. The assistant opens a checkout session with the products the buyer wants. Magento creates a real quote and answers with prices, stock and totals.
2. The assistant adds the buyer, the address and the shipping choice. Magento recalculates the totals.
3. The assistant completes the session. Magento places the order and returns a payment link.
4. The buyer opens the link and pays with your payment provider.
5. You process the order as usual. Webhooks can keep the AI platform informed of the order status.

The buyer pays on the page of your payment provider, here iDEAL through Mollie:

<p>
  <img src="docs/images/payment-ideal-desktop.jpg" alt="Hosted iDEAL payment page on desktop" width="72%">
  <img src="docs/images/payment-ideal-mobile.jpg" alt="Hosted iDEAL payment page on a phone" width="21%">
</p>

## Install

```bash
composer require falconmedia/magento2-agentic-checkout
bin/magento module:enable FalconMedia_AgenticCheckout
bin/magento setup:upgrade
bin/magento cache:flush
```

Cron must run: it sends webhooks, cancels unpaid orders and removes expired sessions (hourly, in batches) and idempotency keys.

## Set up in five steps

1. Install the module of your [payment provider](#supported-payment-providers). Without one an assistant can fill a checkout but not complete it.
2. Go to Stores > Configuration > Sales > Agentic Checkout and choose the method under [Hosted payment](#hosted-payment).
3. Fill in the three [legal links](#legal-links).
4. Create an [API client](#api-clients) for each AI provider and give the key and secret to that provider.
5. Set "Enable agentic checkout API" to Yes.

## Settings

Stores > Configuration > Sales > Agentic Checkout. Every setting can differ per store view. Access is controlled by the ACL resource `FalconMedia_AgenticCheckout::config`.

### General

![General settings of Agentic Checkout in the Magento admin](docs/images/configuration.png)

| Setting | Default | What it does |
| --- | --- | --- |
| Enable agentic checkout API | No | Turns the API on for the store view. |
| API base path | `/acp/v1` | Path below the store URL where the API answers. |
| Publish discovery document | No | Serves `/.well-known/acp.json`, so platforms can find the API. |
| Session lifetime (minutes) | 60 | Open checkouts older than this are removed. |
| Allowed clock skew (seconds) | 300 | Maximum difference between the time in a request and the server time. |
| Requests per minute per client | 120 | Rate limit. 0 turns it off. |
| Guest orders only | Yes | Yes places every order as a guest order. No asks buyers with an account to sign in on the store. |
| Log error messages | No | Adds the error message to the log. Keep off in production, messages can contain request data. |

### Catalog

![Catalog settings](docs/images/settings-catalog.png)

| Setting | Default | What it does |
| --- | --- | --- |
| Allowed product types | Simple | Product types an assistant can order. Products are requested by SKU. |
| Allow backordered items | No | Accepts products that are on backorder. |
| Allow virtual and downloadable products | No | Accepts products without shipping. |
| Allow products that are not visible in the catalog | No | Accepts products with visibility "Not Visible Individually". |

### Fulfillment

![Fulfillment settings](docs/images/settings-fulfillment.png)

| Setting | Default | What it does |
| --- | --- | --- |
| Allowed shipping methods | Empty | Shipping methods the assistant can offer. Empty offers every method that returns a rate. |

### Order limits

![Order limit settings](docs/images/settings-limits.png)

| Setting | Default | What it does |
| --- | --- | --- |
| Minimum order total | 0 | In the base currency. 0 is no minimum. |
| Maximum order total | 500 | In the base currency. 0 is no maximum. |
| Allowed shipping countries | Empty | Empty allows every country the store ships to. |
| Maximum open sessions per client | 50 | Limits how much stock one client can hold. 0 is no limit. |

### Legal links

![Legal link settings](docs/images/settings-legal.png)

| Setting | Default | What it does |
| --- | --- | --- |
| Require all three links before completing | Yes | A checkout cannot be completed while a link is empty. |
| Terms of use, privacy policy and return policy URL | Empty | Links the assistant can show to the buyer. HTTPS only. |

### Hosted payment

![Hosted payment settings](docs/images/settings-payment.png)

| Setting | Default | What it does |
| --- | --- | --- |
| Payment method | Disabled | Method the buyer pays with. The list is empty until a payment add-on is installed. |
| Order status after completion | Pending Payment | Status of the order until the buyer has paid. |
| Cancel unpaid orders after (minutes) | 120 | Cancels unpaid agentic orders, see [Unpaid orders](#unpaid-orders). 0 turns it off. |

### Outbound webhooks

![Outbound webhook settings](docs/images/settings-webhook.png)

| Setting | Default | What it does |
| --- | --- | --- |
| Webhook URL | Empty | Address of the AI platform that receives order updates. HTTPS only. |
| Webhook signing secret | Empty | Signs the webhooks, so the platform can check the sender. Stored encrypted. |
| Events to send | Both | Order created and order updated. |

## API clients

Every AI provider that places orders needs its own API client. Use the provider as the name, because that name is shown on the order:

```bash
bin/magento falconmedia:agentic:client:create "ChatGPT"
bin/magento falconmedia:agentic:client:create "Gemini"
bin/magento falconmedia:agentic:client:list
bin/magento falconmedia:agentic:client:revoke 1
```

The API key and signing secret are shown once, so store them right away. Only a SHA-256 hash of the API key is stored. The signing secret is stored encrypted with the Magento crypt key, because the HMAC check needs the original value.

## Recognizing agentic orders

Sales > Orders has a column "Agentic Checkout" with the name of the API client that placed the order; it is empty for every other order. The filter with the same name shows all agentic orders or the orders of one client. The column and the filter also apply to the CSV and XML export and to mass actions.

![Order overview filtered on agentic orders](docs/images/order-grid-filter.png)

The order page shows a section with the API client and the checkout session id.

![Agentic Checkout section on the order page](docs/images/order-view.png)

The name belongs to the API key and signing secret the request was authenticated with. Do not share one client between providers. Revoked clients keep their name on existing orders and stay in the filter.

Everything is read from the tables of this package. Nothing is added to or written in the `sales_*` tables, and orders placed before version 0.3.0 are recognized too. The column is not sortable, because sorting would need a join on the order grid.

The rest of this page is for developers.

## Requests

Base path default: `/acp/v1`. Every request needs `Authorization: Bearer <api key>`, `API-Version: 2026-01-16`, `Content-Type: application/json` and, for POST, an `Idempotency-Key`.

Signature: `Signature` is the unpadded base64url HMAC-SHA256 of `<Timestamp>.<body>` with the client signing secret. `Timestamp` is a strict RFC 3339 date-time with `Z` or an offset. A signature is accepted once: a second request with the same signature inside twice the clock skew is answered 401 `replayed_request`, so a retry needs a fresh timestamp. The body may be signed as sent or as canonical JSON (sorted keys, no whitespace). Requests outside the allowed clock skew are rejected.

Idempotency follows section 6 of the RFC: a replay returns the stored response, the same key with another body returns 422, a request still in flight returns 409, and 5xx responses are not stored. Keys are kept 24 hours.

Errors use the flat ACP shape `{type, code, message, param}`. Amounts are integers in minor units, computed by ISO 4217 exponent.

## Protocol coverage

| Feature | Status |
| --- | --- |
| POST /checkout_sessions | Implemented |
| GET and POST /checkout_sessions/{id} | Implemented |
| POST /checkout_sessions/{id}/complete | Implemented, needs a payment handler |
| POST /checkout_sessions/{id}/cancel | Implemented |
| Idempotency, API-Version, signature, bearer auth | Implemented |
| Fulfillment options (shipping, digital) | Implemented |
| order_create and order_update webhooks | Implemented |
| Discovery document `/.well-known/acp.json` | Implemented, off by default |
| Hosted payment handler (buyer pays on the store) | Implemented |
| Delegated payment tokens (Delegate Payment spec) | Not implemented, add-on packages |
| Coupons and discounts entered by the agent | Not implemented |
| Pickup and local delivery | Not implemented |
| B2B and customer group pricing | Not implemented |
| Multiple currencies per session | Not implemented, amounts are in the base currency |
| Agentic orders in the admin order grid and on the order page | Implemented |
| Admin grid for sessions and clients | Not implemented, CLI only |

Spec choices where the RFC text and the OpenAPI file differ: the session exposes `payment.handlers` and the payment provider block, selected fulfillment options are returned nested and accepted nested or flat, and discount amounts are positive.

## Payment handlers

Complete stays at 503 until a handler is available. The shipped `hosted_payment` handler is only available when the configured payment method has a pay URL provider. It places the order with that method and the configured status. The buyer is sent to the URL the provider returns as `order.permalink_url`.

A payment integration supplies the pay page per payment method by implementing `FalconMedia\AgenticCheckout\Api\PayUrlProviderInterface` (`getPayUrl(OrderInterface $order): string`) and registering it:

```xml
<type name="FalconMedia\AgenticCheckout\Model\Payment\PayUrlProviderPool">
    <arguments>
        <argument name="providers" xsi:type="array">
            <item name="payment_method_code" xsi:type="object">Vendor\Module\Model\PayUrl</item>
        </argument>
    </arguments>
</type>
```

The method must also be active for the store. A provider that throws is logged and the order permalink falls back to the store home page, so an order save never fails on it. A placement failure (for example a method that is not available for the address) returns a 422 `processing_error` with param `$.payment_data.handler_id` and the reason.

Only registered methods are offered in the admin. No provider is shipped, so a fresh install cannot complete sessions. See [Supported payment providers](#supported-payment-providers) for the packages that add one.

Add-on packages register a handler that implements `FalconMedia\AgenticCheckout\Api\PaymentHandlerInterface`:

```xml
<type name="FalconMedia\AgenticCheckout\Model\Payment\HandlerPool">
    <arguments>
        <argument name="handlers" xsi:type="array">
            <item name="my_handler" xsi:type="object">Vendor\Module\Model\MyHandler</item>
        </argument>
    </arguments>
</type>
```

The interface has `getId()`, `isAvailable()`, `describe()` and `placeOrder(CartInterface, array $paymentData, ?array $authenticationResult, int $storeId): int` returning the order id. Handlers must never store or log card data.

## Unpaid orders

A cron job (`falconmedia_agentic_cancel_unpaid`, every 15 minutes) cancels orders of checkout sessions that are still unpaid (state `new` or `pending_payment`, nothing invoiced) after the lifetime in `Hosted payment > Cancel unpaid orders after (minutes)` (default 120, 0 disables; unpaid orders hold stock until then). Orders are canceled one by one through the order management API, so every cancel fires the usual events and updates `updated_at`. Bank transfer and payment methods whose due date is at or below the lifetime are skipped. Magento core `sales_clean_orders` does not cancel agent orders in other states, so this job is the only cleanup for them; keep Magento cron running.

## ACP requests and sessions

ACP and discovery requests do not start a frontend session and do not set a `PHPSESSID` or `private_content_version` cookie. Replayed idempotent responses return the stored response headers (without per-request ones) plus `Idempotent-Replayed: true`. The fulfillment option amount is the net shipping price and equals the `fulfillment` total line, independent of the tax display configuration. When an address has no shipping method, the session carries an `invalid` error message on `$.fulfillment_details.address`. Countries that require a region reject an unknown state with a field error on `$.fulfillment_details.address.state`.

## Security notes

- API keys are compared with `hash_equals` on a SHA-256 hash. Signatures are compared with `hash_equals`.
- No secrets or card data are logged or returned. Error handling logs the exception class only.
- All request fields are whitelisted and validated. Unknown fields are rejected. Messages are plain text.
- The webhook URL must be https, without credentials, and must resolve to public addresses. Delivery pins the connection to the checked address and does not follow redirects.
- The API answers 403 `https_required` on plain HTTP, before authentication.
- Signatures are always required and single use inside twice the clock skew (database counter, atomic across nodes).
- The rate limit counts per client and, for failed authentication, per remote address. Behind a proxy or CDN configure the Magento trusted proxy headers, or the remote address is the proxy.
- Buyer and fulfillment details of completed and canceled sessions are cleared after 30 days.
- `max_total` defaults to 500 in the store currency; raise it for stores with higher baskets, or set 0 for no limit.
- Webhook targets are checked against an explicit denylist (private, loopback, link-local, carrier-grade NAT, benchmarking, documentation, multicast, reserved, NAT64, 6to4, unique local), including IPv4 addresses embedded in IPv6. Delivery ignores proxy settings.
- Error handling logs the exception class, code and request id; the message is only logged when "Log error messages" is on.
- At most the configured number of sessions can be open per client; the next one returns 429.
- Products must belong to the store website, be enabled, visible (unless allowed) and salable.
- `buyer: null` and `fulfillment_details: null` clear the stored data, an absent key changes nothing.
- Requests are rate limited per client, and failed authentication is limited per address.
- Database access uses bound parameters only.

## Database policy

The package creates its own tables (`falconmedia_agentic_client`, `_session`, `_idempotency`, `_webhook_outbox`, `_throttle`) and never alters native Magento tables or updates native rows in bulk. Sessions reference quote and order rows with foreign keys that cascade on delete. Quotes and orders are created and changed only through the Magento cart and order services.

## Tests

```bash
vendor/bin/phpunit -c package-source/FalconMedia/AgenticCheckout/phpunit.xml
vendor/bin/phpcs --standard=Magento2 package-source/FalconMedia/AgenticCheckout/src
```

## License

MIT
