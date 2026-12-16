import { test, expect } from '../../../fixtures';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { CheckoutPaymentPage } from '../../../pages/storefront/checkout/PaymentPage';
import { OrderPage } from '../../../pages/storefront/checkout/OrderPage';
import { writeConfigVar } from '../../../helpers/config';
import { DEMO_PRODUCT, PREPAYMENT_ID, TEST_ADDRESS, uniqueEmail } from '../../../helpers/shop-data';

/**
 * The terms checkbox on the order overview sits in its own form; the order
 * form sends hidden `ord_agb` fields that o3-theme `widget/check-agb.js` keeps
 * in sync. A tick the browser restored on Back used to show while the order
 * sent "not accepted". The box now starts unticked on every view, as after a
 * reload, so the shopper confirms the terms again.
 */
test.describe('order overview — terms checkbox', () => {
  const email = uniqueEmail('order-agb');

  test.beforeAll(async ({ db }) => {
    await writeConfigVar(db, { name: 'blConfirmAGB', type: 'bool', value: '1' });
  });

  test.afterAll(async ({ db }) => {
    // Back to the shop default (off), not to a value read in beforeAll: a run
    // aborted in between would otherwise leave terms confirmation on for good,
    // and the other checkout specs do not tick the box.
    await writeConfigVar(db, { name: 'blConfirmAGB', type: 'bool', value: '' });
    await db.deleteCustomerByEmail(email);
  });

  test('P0 is unticked again after Back, and the order goes through once ticked', async ({
    storefrontPage: page,
  }) => {
    const catalog = new CatalogPage(page);
    const checkout = new CheckoutPaymentPage(page);
    const order = new OrderPage(page);

    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });
    await checkout.proceedAsGuest({ email, ...TEST_ADDRESS });
    await checkout.payWith(PREPAYMENT_ID);
    await expect(order.confirmForm).toBeVisible();

    const terms = page.locator('#checkAgbTop');
    const sentTerms = order.confirmForm.locator('input[name="ord_agb"]');
    await terms.check();
    await expect(sentTerms).toHaveValue('1');

    // Leave the overview and come back with the browser's Back button.
    await page.goto('/index.php?cl=payment', { waitUntil: 'domcontentloaded' });
    await page.goBack({ waitUntil: 'load' });
    await expect(order.confirmForm).toBeVisible();

    // What the box shows is what the order sends: not accepted.
    await expect(terms).not.toBeChecked();
    await expect(sentTerms).toHaveValue('0');

    await terms.check();
    await expect(sentTerms).toHaveValue('1');
    await order.submitOrder();
    await expect(order.thankYou).toBeVisible();
  });
});
