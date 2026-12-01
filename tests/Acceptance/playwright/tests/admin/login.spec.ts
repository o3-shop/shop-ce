import { test, expect } from '../../fixtures';
import { AdminLoginPage } from '../../pages/admin/LoginPage';

const ADMIN_USER = process.env.ADMIN_USER ?? 'admin@example.com';
const ADMIN_PASS = process.env.ADMIN_PASS ?? 'admin123';

test.describe('admin login and logout', () => {
  // `adminContext` is a fresh, unauthenticated browser context (the
  // `adminPage` fixture is what logs in).
  test('P0 valid credentials open the framed admin; logout returns to the login form', async ({
    adminContext,
  }) => {
    const login = new AdminLoginPage(await adminContext.newPage());

    await login.goto();
    await expect(login.form).toBeVisible();
    await login.login(ADMIN_USER, ADMIN_PASS);
    await expect(login.frameset).toHaveCount(1);
    await expect(login.form).toHaveCount(0);

    await login.logout();
    await expect(login.form).toBeVisible();
    await expect(login.frameset).toHaveCount(0);
  });

  test('P0 a wrong password shows an error and stays on the login form', async ({
    adminContext,
  }) => {
    const login = new AdminLoginPage(await adminContext.newPage());

    await login.goto();
    await login.login(ADMIN_USER, `${ADMIN_PASS}-wrong`);
    await expect(login.errorBox).toBeVisible();
    await expect(login.form).toBeVisible();
    await expect(login.frameset).toHaveCount(0);
  });

  test('P0 an unknown user is rejected', async ({ adminContext }) => {
    const login = new AdminLoginPage(await adminContext.newPage());

    await login.goto();
    await login.login('nobody@example.test', ADMIN_PASS);
    await expect(login.errorBox).toBeVisible();
    await expect(login.frameset).toHaveCount(0);
  });
});
