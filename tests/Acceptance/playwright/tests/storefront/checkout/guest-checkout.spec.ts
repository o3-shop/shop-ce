import { test, expect } from '../../../fixtures';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { CheckoutPaymentPage } from '../../../pages/storefront/checkout/PaymentPage';
import { OrderPage } from '../../../pages/storefront/checkout/OrderPage';
import { DEMO_PRODUCT, PREPAYMENT_ID, TEST_ADDRESS, uniqueEmail } from '../../../helpers/shop-data';

test.describe('guest checkout with prepayment', () => {
  const email = uniqueEmail('guest-checkout');

  test.afterAll(async ({ db }) => {
    await db.deleteCustomerByEmail(email);
  });

  test('P0 guest orders a demo product and gets the thank-you page and confirmation mail', async ({
    storefrontPage,
    db,
    mailpit,
  }) => {
    const catalog = new CatalogPage(storefrontPage);
    const checkout = new CheckoutPaymentPage(storefrontPage);
    const order = new OrderPage(storefrontPage);

    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });

    await checkout.proceedAsGuest({ email, ...TEST_ADDRESS });
    await checkout.payWith(PREPAYMENT_ID);

    // Order overview: the product and a positive total are shown before the order is placed.
    await expect(order.confirmForm).toBeVisible();
    await expect(order.productsTotalGross).toContainText(DEMO_PRODUCT.price);
    await expect(order.grandTotal).toBeVisible();
    await order.submitOrder();

    await expect(order.thankYou).toBeVisible();
    const orderNr = await order.thankYouOrderNumber();
    expect(orderNr).not.toBeNull();

    // The order exists for this guest and was paid by prepayment.
    const orders = await db.findOrdersByUserEmail(email);
    expect(orders).toHaveLength(1);
    expect(orders[0]?.paymentType).toBe(PREPAYMENT_ID);
    expect(orders[0]?.orderNr).toBe(orderNr);

    // Order confirmation reaches Mailpit and names the order number.
    const message = await mailpit.waitForMessage({ to: email });
    const body = await mailpit.getMessageBody(message.ID);
    expect(`${message.Subject} ${body.text}`).toContain(String(orderNr));
  });
});
