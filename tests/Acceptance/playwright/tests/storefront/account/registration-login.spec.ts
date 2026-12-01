import { test, expect } from '../../../fixtures';
import { AccountPage } from '../../../pages/storefront/account/AccountPage';
import { TEST_ADDRESS, uniqueEmail } from '../../../helpers/shop-data';

test.describe('customer registration and login', () => {
  const email = uniqueEmail('registration');
  const password = 'Sup3r-secret-pw';
  const emails = [email];

  test.afterAll(async ({ db }) => {
    for (const e of emails) await db.deleteCustomerByEmail(e);
  });

  test('P0 new customer registers, logs out, logs in again; wrong password is rejected', async ({
    storefrontPage,
    db,
  }) => {
    const account = new AccountPage(storefrontPage);

    // Registration creates the account and logs the customer in.
    await account.register({ email, password, ...TEST_ADDRESS });
    expect(await db.findUserIdByEmail(email)).not.toBeNull();
    await account.gotoAccount();
    await expect(account.logoutLink).toBeVisible();

    // Logout: the account page offers the login form again.
    await account.logout();
    await expect(account.loginForm).toBeVisible();
    await expect(account.logoutLink).toHaveCount(0);

    // Wrong password: error shown, still logged out.
    await account.login(email, `${password}-wrong`);
    await expect(account.errorMessage).toBeVisible();
    await expect(account.loginForm).toBeVisible();
    await expect(account.logoutLink).toHaveCount(0);

    // Correct password: logged in.
    await account.login(email, password);
    await expect(account.logoutLink).toBeVisible();
    await expect(account.loginForm).toHaveCount(0);
  });

  test('P1 registering an already used e-mail address is rejected', async ({
    storefrontPage,
    browser,
    db,
  }) => {
    const takenEmail = uniqueEmail('registration-dup');
    emails.push(takenEmail);
    await new AccountPage(storefrontPage).register({ email: takenEmail, password, ...TEST_ADDRESS });
    await expect.poll(() => db.findUserIdByEmail(takenEmail)).not.toBeNull();

    // A second visitor tries the same address.
    const context = await browser.newContext();
    try {
      const account = new AccountPage(await context.newPage());
      await account.register({ email: takenEmail, password, ...TEST_ADDRESS });
      await expect(account.errorMessage).toBeVisible();
      const rows = await db.query<{ c: number }>(`SELECT COUNT(*) AS c FROM oxuser WHERE OXUSERNAME = ?`, [takenEmail]);
      expect(rows[0]?.c).toBe(1);
    } finally {
      await context.close();
    }
  });
});
