import { Page, Locator } from '@playwright/test';
import { URLS } from '../../helpers/urls';

/**
 * Admin login. In normal test runs the admin is already authenticated via
 * `globalSetup.ts` + storageState — this Page Object is for tests that
 * explicitly cover the login flow itself (or that intentionally start
 * unauthenticated).
 */
export class AdminLoginPage {
  constructor(private readonly page: Page) {}

  async goto(): Promise<void> {
    await this.page.goto(URLS.adminLogin, { waitUntil: 'domcontentloaded' });
  }

  async login(user: string, password: string): Promise<void> {
    await this.page.locator('#usr').fill(user);
    await this.page.locator('#pwd').fill(password);
    await Promise.all([
      this.page.waitForLoadState('domcontentloaded'),
      this.page.locator('form#login input[type="submit"]').click(),
    ]);
  }

  /** The login form; only present while logged out. */
  get form(): Locator {
    return this.page.locator('form#login');
  }

  /** Error box rendered above the form after a rejected login. */
  get errorBox(): Locator {
    return this.page.locator('.errorbox');
  }

  /** Framed admin home; only present while logged in. */
  get frameset(): Locator {
    return this.page.locator('frame[name="basefrm"]');
  }

  /** Header-frame "Logout" link of the framed admin. */
  get logoutLink(): Locator {
    return this.page.frameLocator('frame[name="header"]').locator('#logoutlink');
  }

  async logout(): Promise<void> {
    await this.logoutLink.click();
  }
}
