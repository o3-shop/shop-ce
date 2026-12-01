import { test, expect } from '../../../fixtures';
import { AccountPage } from '../../../pages/storefront/account/AccountPage';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { CheckoutPaymentPage } from '../../../pages/storefront/checkout/PaymentPage';
import { OrderPage } from '../../../pages/storefront/checkout/OrderPage';
import { DEMO_PRODUCT, PREPAYMENT_ID, TEST_ADDRESS, parsePrice, uniqueEmail } from '../../../helpers/shop-data';

/** Flip to false when the o3-theme `empty()` bug in account/order.html.twig is fixed. */
const KNOWN_BUG_MY_ORDERS_CRASHES = true;

test.describe('account order history', () => {
  const email = uniqueEmail('order-history');
  const password = 'Sup3r-secret-pw';

  test.afterAll(async ({ db }) => {
    await db.deleteCustomerByEmail(email);
  });

  test('P0 a customer sees a placed order under "my orders"; other visitors do not', async ({
    storefrontPage,
    browser,
    db,
  }) => {
    const account = new AccountPage(storefrontPage);
    const checkout = new CheckoutPaymentPage(storefrontPage);
    const catalog = new CatalogPage(storefrontPage);
    const order = new OrderPage(storefrontPage);

    test.fail(
      KNOWN_BUG_MY_ORDERS_CRASHES,
      'o3-theme b-2.0: page/account/order.html.twig calls the undefined Twig function empty(), ' +
        'so cl=account_order renders the maintenance page. Remove this annotation once the theme is fixed.',
    );

    await account.register({ email, password, ...TEST_ADDRESS });

    // Place an order through the storefront.
    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });
    await checkout.proceedAsLoggedInCustomer();
    await checkout.payWith(PREPAYMENT_ID);
    await order.submitOrder();
    await expect(order.thankYou).toBeVisible();
    const orderNr = await order.thankYouOrderNumber();
    expect(orderNr).not.toBeNull();

    // The order exists server-side, so any failure below is the order list itself.
    expect(await db.findOrdersByUserEmail(email)).toHaveLength(1);

    // The order is listed with its number and total.
    await account.gotoOrders();
    await expect(account.orderRows).toHaveCount(1);
    await expect(account.orderRows.first()).toContainText(`#${orderNr}`);
    const [stored] = await db.findOrdersByUserEmail(email);
    expect(parsePrice(await account.orderTotal(orderNr as number).textContent())).toBeCloseTo(
      stored?.totalSum ?? -1,
      2,
    );

    // Orders are private: another visitor's history does not list it.
    const other = await browser.newContext();
    try {
      const otherPage = await other.newPage();
      await otherPage.goto('/index.php?cl=account_order', { waitUntil: 'domcontentloaded' });
      await expect(otherPage.locator('.account_order__ordernumber')).toHaveCount(0);
    } finally {
      await other.close();
    }
  });
});
