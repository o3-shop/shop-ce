import type { Page } from '@playwright/test';
import { test, expect } from '../../../fixtures';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { CheckoutPaymentPage } from '../../../pages/storefront/checkout/PaymentPage';
import { OrderPage } from '../../../pages/storefront/checkout/OrderPage';
import { writeConfigVar } from '../../../helpers/config';
import { DEMO_PRODUCT, PREPAYMENT_ID, TEST_ADDRESS, uniqueEmail } from '../../../helpers/shop-data';

/**
 * The terms and product agreement checkboxes on the order overview sit in
 * their own form; the order form sends hidden `ord_agb`,
 * `oxdownloadableproductsagreement` and `oxserviceproductsagreement` fields
 * that o3-theme `widget/check-agb.js` keeps in sync. A tick the browser
 * restored on Back used to show while the order sent "not accepted". The boxes
 * now start unticked on every view, as after a reload, so the shopper confirms
 * them again.
 */
test.describe('order overview — terms and product agreement checkboxes', () => {
  const emails: string[] = [];

  test.beforeAll(async ({ db }) => {
    await writeConfigVar(db, { name: 'blConfirmAGB', type: 'bool', value: '1' });
  });

  test.afterAll(async ({ db }) => {
    // Back to the shop default (off), not to a value read in beforeAll: a run
    // aborted in between would otherwise leave terms confirmation on for good,
    // and the other checkout specs do not tick the box.
    await writeConfigVar(db, { name: 'blConfirmAGB', type: 'bool', value: '' });
    for (const email of emails) {
      await db.deleteCustomerByEmail(email);
    }
  });

  async function toOrderOverview(page: Page, email: string): Promise<OrderPage> {
    const catalog = new CatalogPage(page);
    const checkout = new CheckoutPaymentPage(page);
    const order = new OrderPage(page);

    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });
    await checkout.proceedAsGuest({ email, ...TEST_ADDRESS });
    await checkout.payWith(PREPAYMENT_ID);
    await expect(order.confirmForm).toBeVisible();
    return order;
  }

  test('P0 is unticked again after Back, and the order goes through once ticked', async ({
    storefrontPage: page,
  }) => {
    const email = uniqueEmail('order-agb');
    emails.push(email);
    const order = await toOrderOverview(page, email);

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

  test('P1 the service product agreement restarts unticked after Back and is required to order', async ({
    storefrontPage: page,
    db,
  }) => {
    const email = uniqueEmail('order-agb-service');
    emails.push(email);
    const [article] = await db.query<{ OXNONMATERIAL: number; OXSHOWCUSTOMAGREEMENT: number }>(
      `SELECT OXNONMATERIAL, OXSHOWCUSTOMAGREEMENT FROM oxarticles WHERE OXID = ?`,
      [DEMO_PRODUCT.id],
    );
    if (!article) {
      throw new Error(`Demo article ${DEMO_PRODUCT.id} not found`);
    }
    await db.execute(`UPDATE oxarticles SET OXNONMATERIAL = 1, OXSHOWCUSTOMAGREEMENT = 1 WHERE OXID = ?`, [
      DEMO_PRODUCT.id,
    ]);
    try {
      const order = await toOrderOverview(page, email);
      const terms = page.locator('#checkAgbTop');
      const serviceAgreement = page.locator('#oxserviceproductsagreement');
      const sentTerms = order.confirmForm.locator('input[name="ord_agb"]');
      const sentServiceAgreement = order.confirmForm.locator('input[name="oxserviceproductsagreement"]');

      await expect(serviceAgreement).toBeVisible();
      await expect(sentServiceAgreement).toHaveValue('0');

      // Tick both, leave the overview and come back with the browser's Back button.
      await terms.check();
      await serviceAgreement.check();
      await expect(sentServiceAgreement).toHaveValue('1');
      await page.goto('/index.php?cl=payment', { waitUntil: 'domcontentloaded' });
      await page.goBack({ waitUntil: 'load' });
      await expect(order.confirmForm).toBeVisible();

      // What the boxes show is what the order sends: not accepted.
      await expect(terms).not.toBeChecked();
      await expect(sentTerms).toHaveValue('0');
      await expect(serviceAgreement).not.toBeChecked();
      await expect(sentServiceAgreement).toHaveValue('0');

      // Terms ticked, the product agreement not: the order is rejected.
      await terms.check();
      await expect(sentTerms).toHaveValue('1');
      await expect(sentServiceAgreement).toHaveValue('0');
      await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), order.submitOrder()]);
      await expect(order.thankYou).toHaveCount(0);
      await expect(order.confirmForm).toBeVisible();
      await expect(terms).not.toBeChecked();
      await expect(serviceAgreement).not.toBeChecked();

      // Tick both: the order goes through.
      await terms.check();
      await serviceAgreement.check();
      await expect(sentTerms).toHaveValue('1');
      await expect(sentServiceAgreement).toHaveValue('1');
      await order.submitOrder();
      await expect(order.thankYou).toBeVisible();
    } finally {
      await db.execute(`UPDATE oxarticles SET OXNONMATERIAL = ?, OXSHOWCUSTOMAGREEMENT = ? WHERE OXID = ?`, [
        article.OXNONMATERIAL,
        article.OXSHOWCUSTOMAGREEMENT,
        DEMO_PRODUCT.id,
      ]);
    }
  });
});
