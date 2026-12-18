import { Page, Locator } from '@playwright/test';
import { BaseStorefrontPage } from '../BaseStorefrontPage';

const DEFAULT_COUNTRY_ID = 'a7c40f631fc920687.20179984'; // Germany

export interface RegistrationInput {
  email: string;
  password: string;
  firstName: string;
  lastName: string;
  street: string;
  streetNo: string;
  zip: string;
  city: string;
  countryId?: string;
}

/**
 * POM for the customer account: registration (cl=register), login
 * (cl=account), logout and "my orders" (cl=account_order).
 */
export class AccountPage extends BaseStorefrontPage {
  constructor(page: Page) {
    super(page);
  }

  // ── registration ────────────────────────────────────────────────────

  async gotoRegister(): Promise<void> {
    await this.page.goto('/index.php?cl=register', { waitUntil: 'domcontentloaded' });
  }

  async register(input: RegistrationInput): Promise<void> {
    await this.gotoRegister();
    await this.page.locator('#userLoginName').fill(input.email);
    await this.page.locator('#userPassword').fill(input.password);
    await this.page.locator('#userPasswordConfirm').fill(input.password);
    await this.page.locator('#invadr_oxuser__oxfname').fill(input.firstName);
    await this.page.locator('#invadr_oxuser__oxlname').fill(input.lastName);
    await this.page.locator('#invadr_oxuser__oxstreet').fill(input.street);
    await this.page.locator('#invadr_oxuser__oxstreetnr').fill(input.streetNo);
    await this.page.locator('#invadr_oxuser__oxzip').fill(input.zip);
    await this.page.locator('#invadr_oxuser__oxcity').fill(input.city);
    await this.page.locator('#invCountrySelect').selectOption(input.countryId ?? DEFAULT_COUNTRY_ID);
    await this.page.locator('#accUserSaveTop').click();
  }

  // ── login / logout ──────────────────────────────────────────────────

  async gotoLogin(): Promise<void> {
    await this.page.goto('/index.php?cl=account', { waitUntil: 'domcontentloaded' });
  }

  /** Login form of the account page (not the checkout one). */
  get loginForm(): Locator {
    return this.page.locator('form[name="login"]');
  }

  async login(email: string, password: string): Promise<void> {
    await this.loginForm.locator('input[name="lgn_usr"]').fill(email);
    await this.loginForm.locator('input[name="lgn_pwd"]').fill(password);
    await this.loginForm.locator('button[type="submit"]').click();
  }

  /** Account-menu logout button; rendered on `cl=account*` for a logged-in customer only. */
  get logoutLink(): Locator {
    return this.page.locator('a.account__menu-logout');
  }

  async gotoAccount(): Promise<void> {
    await this.page.goto('/index.php?cl=account', { waitUntil: 'domcontentloaded' });
  }

  async logout(): Promise<void> {
    await this.gotoAccount();
    await this.logoutLink.click();
  }

  /** Error banner (rejected login, rejected registration, ...). */
  get errorMessage(): Locator {
    return this.page.locator('.alert-danger');
  }

  // ── orders ──────────────────────────────────────────────────────────

  async gotoOrders(): Promise<void> {
    await this.page.goto('/index.php?cl=account_order', { waitUntil: 'domcontentloaded' });
  }

  /** Order total shown in the row of the given order number. */
  orderTotal(orderNr: number): Locator {
    return this.page
      .locator('.account_order')
      .filter({ has: this.page.locator('.account_order__ordernumber', { hasText: `#${orderNr}` }) })
      .locator('.account_order__sum');
  }

  /** One element per order; carries the order number as `#<nr>`. */
  get orderRows(): Locator {
    return this.page.locator('.account_order__ordernumber');
  }
}
