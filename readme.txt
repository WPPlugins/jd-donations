=== JD Donations ===
Contributors: ossolution
Tags: donation, donations, fundraising, nonprofit, charity
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept donations with Stripe, PayPal and offline payments. Fundraising campaigns with goals and progress bars. 0% platform fees.

== Description ==

JD Donations is the WordPress edition of Joom Donation. Create fundraising campaigns, embed a donation form anywhere and accept payments with no extra platform fee. Only the payment provider's own fees apply.

= Video overview =

https://www.youtube.com/watch?v=aKuXcFhqfd4

[Visit the official JD Donations product page](https://joomdonation.com/add-ons/wordpress-add-ons/jd-donations.html) for a feature overview and a link to download the free plugin.


= Campaigns =

* Unlimited campaigns with goal, end date, preset amounts, custom amount and minimum/maximum amount
* Optionally close a campaign when its goal is reached
* Campaign pages show a progress bar and the donation form automatically
* A "Campaigns" page with a grid of campaign cards is created on activation

= Donation form =

* Responsive form with amount buttons, a custom amount, donor details, optional contact fields, anonymous option, comment and privacy consent
* Live donation summary
* Optional payment fee per gateway (fixed and/or percent), which the donor can choose to cover
* Works with page caching: guests are protected by a signed timestamp, a honeypot field and a rate limit

= Payments =

* Stripe Checkout (one-time; cards, wallets and local payment methods offered by Stripe), with test mode
* PayPal Standard (one-time), with sandbox mode; you only enter your PayPal account email
* Offline payments (bank transfer, cheque, cash) with instructions shown and emailed to the donor
* Online payments are confirmed server-side (Stripe API and webhooks, PayPal IPN) before a donation is marked completed

= Blocks and shortcodes =

* Donation form: block and `[jddn_donation_form campaign="ID"]`
* Campaign progress: block and `[jddn_campaign_progress campaign="ID"]`
* Donor wall: block and `[jddn_donor_wall campaign="ID" limit="10"]`
* Donation thermometer: block, widget and `[jddn_thermometer]`
* Campaign grid: `[jddn_campaigns]`
* Donor's own donation history: `[jddn_donation_history]`
* Thank-you page: `[jddn_confirmation]`

= Administration =

* Dashboard with totals, a daily chart, top campaigns and recent donations
* Statistics page with paid and refunded amounts over time
* Donations list with status, campaign and date filters, bulk delete, edit, "Mark received", "Resend receipt" and CSV export
* Donor receipt, admin notification and offline instruction emails with editable subjects and bodies using `{tags}`
* Import campaigns and donations from a Joom Donation (Joomla) database

= Privacy =

* Personal data export and erasure through the WordPress privacy tools; erasure anonymises donations and keeps amounts for accounting
* Storing donor IP addresses is off by default
* Suggested privacy policy text is added to the WordPress privacy policy guide

Templates can be overridden in your theme in a `jd-donations` folder.

== Installation ==

1. Upload the `jd-donations` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
2. Activate the plugin. It creates its database tables and the "Campaigns", "Thank You for Your Donation" and "My Donations" pages.
3. Go to JD Donations → Settings and choose your currency.
4. Go to JD Donations → Payment Gateways, enable Stripe, PayPal and/or Offline and enter their settings.
5. Create a campaign under JD Donations → Campaigns. The donation form appears on the campaign page; you can also add it to any page with the Donation Form block or shortcode.

== Frequently Asked Questions ==

= Does the plugin take a fee from donations? =

No. JD Donations adds no platform fee. Stripe and PayPal charge their usual processing fees.

= Which currencies are supported? =

You choose one site currency. A payment gateway is hidden on the form when it does not support that currency. Amounts are never converted to another currency.

= Can I test payments? =

Yes. Stripe has a test mode with separate test keys and PayPal has a sandbox mode. Test donations are excluded from statistics and campaign totals.

= Can I keep my API keys out of the database? =

Yes. Any setting can be defined in `wp-config.php` as a constant named `JDDN_` plus the setting key in upper case, for example `JDDN_STRIPE_SECRET_KEY`.

= Does the donation form work without JavaScript? =

No. The form requires JavaScript.

= Is data deleted when I uninstall the plugin? =

Only if you enable "delete data on uninstall" in the Advanced settings. It is off by default.

== External services ==

This plugin connects to the following third-party services only after you enable and configure them on the Payment Gateways screen.

**Stripe** (https://stripe.com) processes card and other online payments.

* When a donor submits the form with Stripe selected, the plugin asks Stripe to create a Checkout Session and sends: the amount and currency, the campaign title, the donor's email address, a donation reference and ID, your site's URL and the return URLs. The donor enters payment details on Stripe's own page; this site never receives card data.
* When the donor returns, the plugin retrieves that Checkout Session from Stripe to confirm the payment.
* Stripe sends payment and refund notifications (webhooks) to your site.
* Stripe Services Agreement: https://stripe.com/legal/ssa
* Stripe Privacy Policy: https://stripe.com/privacy

**PayPal** (https://www.paypal.com) processes PayPal payments.

* When a donor submits the form with PayPal selected, the donor's browser is sent to PayPal with: your PayPal account email, the amount and currency, the campaign title, a donation reference and ID, the donor's first name, last name and email address, and the return URLs.
* PayPal sends payment notifications (IPN) to your site. The plugin posts each notification back to PayPal unchanged to verify that it is genuine.
* PayPal User Agreement: https://www.paypal.com/us/legalhub/useragreement-full
* PayPal Privacy Statement: https://www.paypal.com/us/legalhub/privacy-full

== Screenshots ==

1. JD Donations on desktop and mobile, showing a fundraising site and a campaign page with a progress bar and donation form.
2. Donation form with preset and custom amounts, donor details, payment options, and a live donation summary.
3. Mobile donation flow, from viewing a campaign and choosing an amount to selecting a payment method.
4. Campaign grid showing multiple fundraisers, each with its own goal and amount raised.
5. Donation thermometers showing the amount raised and progress toward each campaign goal. Add them as a block, widget, or shortcode.
6. Payment options for one-time donations: Stripe Checkout, PayPal, and offline methods such as bank transfer, cheque, or cash.
7. Public donor wall showing recent gifts while keeping donors who choose to give anonymously unnamed.
8. WordPress dashboard showing fundraising totals, daily donation trends, and offline payments awaiting confirmation.
9. Fundraising statistics and donation records. Filter donations by status, campaign, or date, then export the results to CSV.
10. Migration screen for importing campaigns, donors, and donations from Joom Donation for Joomla without emailing past donors.


== Changelog ==

= 1.0.0 =
* Initial release.
