import type { Page } from '@playwright/test';
import { test, expect } from '../../../fixtures';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { CheckoutPaymentPage } from '../../../pages/storefront/checkout/PaymentPage';
import { DEMO_PRODUCT, PREPAYMENT_ID, TEST_ADDRESS, uniqueEmail } from '../../../helpers/shop-data';

/** Demo UPS shipping sets ("Beispiel Set1: UPS 48 Std." / "UPS 24 Std. Express"). */
const UPS_DELIVERY_SET_IDS = ['1b842e732a23255b1.91207750', '1b842e732a23255b1.91207751'];

/**
 * Choosing a shipping method submits the form on change, so the payment page
 * reloads for every choice. After a keyboard choice the focus must return to
 * the selected method (o3-theme `widget/shipping-set.js`); otherwise each arrow
 * key press drops the focus and the next one does nothing.
 */
test.describe('payment step — choosing the shipping method', () => {
  const assignments: string[] = [];
  const emails: string[] = [];

  test.beforeAll(async ({ db }) => {
    for (const deliverySetId of UPS_DELIVERY_SET_IDS) {
      assignments.push(await db.assignPaymentToDeliverySet(PREPAYMENT_ID, deliverySetId));
    }
  });

  test.afterAll(async ({ db }) => {
    for (const oxid of assignments) {
      await db.removePaymentAssignment(oxid);
    }
    for (const email of emails) {
      await db.deleteCustomerByEmail(email);
    }
  });

  async function gotoPaymentStep(page: Page, prefix: string): Promise<void> {
    const email = uniqueEmail(prefix);
    emails.push(email);
    const catalog = new CatalogPage(page);
    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });
    await new CheckoutPaymentPage(page).proceedAsGuest({ email, ...TEST_ADDRESS });
  }

  test('P1 the arrow keys move through the shipping methods, one reload per step', async ({
    storefrontPage: page,
  }) => {
    await gotoPaymentStep(page, 'shipping-set-keys');
    const shippingSets = page.locator('form.payment__delivery input[name="sShipSet"]');
    await expect(shippingSets).toHaveCount(3);
    const selected = page.locator('form.payment__delivery input[name="sShipSet"]:checked');

    await selected.focus();
    const visited = [await selected.getAttribute('value')];
    for (let step = 0; step < 2; step++) {
      await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.keyboard.press('ArrowDown')]);

      const value = await selected.getAttribute('value');
      expect(visited).not.toContain(value);
      visited.push(value);
      await expect(selected).toBeFocused();
    }
  });

  test('P2 a mouse choice does not move the focus', async ({ storefrontPage: page }) => {
    await gotoPaymentStep(page, 'shipping-set-mouse');
    const other = page.locator('form.payment__delivery input[name="sShipSet"]:not(:checked)').first();
    const value = await other.getAttribute('value');

    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), other.click()]);

    const chosen = page.locator(`form.payment__delivery input[name="sShipSet"][value="${value}"]`);
    await expect(chosen).toBeChecked();
    await expect(chosen).not.toBeFocused();
  });
});
