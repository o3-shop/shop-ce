import { test, expect } from '../../../fixtures';
import { AccountPage } from '../../../pages/storefront/account/AccountPage';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { CheckoutPaymentPage } from '../../../pages/storefront/checkout/PaymentPage';
import { OrderPage } from '../../../pages/storefront/checkout/OrderPage';
import {
  DEMO_PRODUCT,
  PREPAYMENT_ID,
  TEST_ADDRESS,
  parsePrice,
  uniqueEmail,
} from '../../../helpers/shop-data';

test.describe('registered customer checkout with prepayment', () => {
  const email = uniqueEmail('customer-checkout');
  const password = 'Sup3r-secret-pw';

  test.afterAll(async ({ db }) => {
    await db.deleteCustomerByEmail(email);
  });

  test('P0 customer logs in during checkout; order overview totals match the basket', async ({
    storefrontPage,
    db,
    mailpit,
  }) => {
    const account = new AccountPage(storefrontPage);
    const catalog = new CatalogPage(storefrontPage);
    const checkout = new CheckoutPaymentPage(storefrontPage);
    const order = new OrderPage(storefrontPage);

    // An existing customer who is currently logged out.
    await account.register({ email, password, ...TEST_ADDRESS });
    await account.gotoAccount();
    await expect(account.logoutLink).toBeVisible();
    await account.logout();
    await expect(account.loginForm).toBeVisible();

    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });

    await order.gotoBasket();
    await expect(order.productsTotalGross).toContainText(DEMO_PRODUCT.price);
    const basketProductsTotal = parsePrice(await order.productsTotalGross.textContent());

    await checkout.proceedAsCustomer(email, password);
    await checkout.payWith(PREPAYMENT_ID);

    // Order overview shows the same product total as the basket did.
    await expect(order.confirmForm).toBeVisible();
    expect(parsePrice(await order.productsTotalGross.textContent())).toBe(basketProductsTotal);
    const overviewGrandTotal = parsePrice(await order.grandTotal.textContent());
    expect(overviewGrandTotal).toBeGreaterThanOrEqual(basketProductsTotal);

    await order.submitOrder();
    await expect(order.thankYou).toBeVisible();

    // The stored order carries exactly the total that was shown on the overview.
    const orders = await db.findOrdersByUserEmail(email);
    expect(orders).toHaveLength(1);
    expect(orders[0]?.totalSum).toBeCloseTo(overviewGrandTotal, 2);
    expect(orders[0]?.paymentType).toBe(PREPAYMENT_ID);

    await mailpit.waitForMessage({ to: email, subject: String(orders[0]?.orderNr) });
  });
});
