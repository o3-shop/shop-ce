import { test, expect } from '../../../fixtures';
import { AccountPage } from '../../../pages/storefront/account/AccountPage';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { DEMO_PRODUCT, TEST_ADDRESS, uniqueEmail } from '../../../helpers/shop-data';

/**
 * Choosing another saved shipping address on the user step sends the whole
 * form without saving it (o3-theme `widget/shippingaddress.js`) and shows the
 * page again. What the shopper typed must survive that reload: the core used
 * to show the stored order remark and newsletter state instead of the posted
 * ones (`UserController::getOrderRemark()` / `isNewsSubscribed()`).
 */
test.describe('user step — switching the saved shipping address', () => {
  const email = uniqueEmail('user-step');

  test.afterAll(async ({ db }) => {
    await db.deleteCustomerByEmail(email);
  });

  test('P1 keeps the typed order remark and newsletter choice', async ({ storefrontPage: page, db }) => {
    const account = new AccountPage(page);
    const catalog = new CatalogPage(page);

    await account.register({ email, password: 'Sup3r-secret-pw', ...TEST_ADDRESS });
    await account.gotoAccount();
    await expect(account.logoutLink).toBeVisible();

    const userId = await db.findUserIdByEmail(email);
    expect(userId).not.toBeNull();
    const first = await db.seedShippingAddress(userId!, { ...TEST_ADDRESS, lastName: 'First', city: 'Erststadt' });
    const second = await db.seedShippingAddress(userId!, { ...TEST_ADDRESS, lastName: 'Second', city: 'Zweitstadt' });

    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });

    await page.goto('/index.php?cl=user', { waitUntil: 'domcontentloaded' });
    const form = page.locator('form.user');

    // Show the saved addresses ("use billing address for shipping" off).
    await form.locator('label[for="user__shippingaddress-chance"]').click();
    const firstRadio = form.locator(`input[name="oxaddressid"][value="${first}"]`);
    const secondRadio = form.locator(`input[name="oxaddressid"][value="${second}"]`);
    await expect(firstRadio).toBeVisible();
    // The first saved address is preselected.
    const target = (await firstRadio.isChecked()) ? secondRadio : firstRadio;

    const remark = form.locator('textarea[name="order_remark"]');
    const newsletter = form.locator('#subscribeNewsletter');
    await remark.fill('Please ring twice');
    await expect(newsletter).not.toBeChecked();
    await newsletter.check();

    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), target.click()]);

    await expect(target).toBeChecked();
    await expect(remark).toHaveValue('Please ring twice');
    await expect(newsletter).toBeChecked();
  });
});
