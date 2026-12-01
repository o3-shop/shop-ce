import { Page, Locator } from '@playwright/test';
import { BaseStorefrontPage } from '../BaseStorefrontPage';

/**
 * POM for the basket (cl=basket), the order overview (cl=order) and the
 * thank-you page (cl=thankyou). The basket-totals block is the same partial
 * (`basketcontents`) on basket, payment and order, so one set of locators
 * serves all three.
 */
export class OrderPage extends BaseStorefrontPage {
  constructor(page: Page) {
    super(page);
  }

  // ── basket ──────────────────────────────────────────────────────────

  async gotoBasket(): Promise<void> {
    await this.page.goto('/index.php?cl=basket', { waitUntil: 'domcontentloaded' });
  }

  /** "Continue" button of the basket page; leads to the user step. */
  get basketContinueButton(): Locator {
    return this.page.locator('form.basket__proceed button[type="submit"]');
  }

  // ── totals (basket / payment / order) ───────────────────────────────

  get productsTotalGross(): Locator {
    return this.page.locator('#basketTotalProductsGross').first();
  }

  /** Final sum to pay (products + shipping + payment fees). */
  get grandTotal(): Locator {
    return this.page.locator('.basket__summary td.lead').first();
  }

  get deliveryGross(): Locator {
    return this.page.locator('#basketDeliveryGross').first();
  }

  // ── order overview ──────────────────────────────────────────────────

  /** The order-confirmation form (carries the AGB checkbox and submit). */
  get confirmForm(): Locator {
    return this.page.locator('form.order__navi');
  }

  async submitOrder(): Promise<void> {
    await this.confirmForm.locator('button[type="submit"]').click();
  }

  // ── thank you ───────────────────────────────────────────────────────

  get thankYou(): Locator {
    return this.page.locator('.thankyou');
  }

  /** Order number shown on the thank-you page, or null if not found. */
  async thankYouOrderNumber(): Promise<number | null> {
    const text = (await this.thankYou.locator('strong').first().textContent()) ?? '';
    const match = text.match(/\d+/);
    return match ? Number(match[0]) : null;
  }
}
