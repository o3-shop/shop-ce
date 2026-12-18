import { Page, Locator } from '@playwright/test';
import { BaseStorefrontPage } from '../BaseStorefrontPage';

/**
 * POM for catalog browsing: header search, search result list, product
 * details page and the header mini basket (offcanvas).
 *
 * Selectors are language-independent (ids / component classes of the Twig
 * o3-theme), so the specs do not depend on the active shop language.
 */
export class CatalogPage extends BaseStorefrontPage {
  constructor(page: Page) {
    super(page);
  }

  async gotoHome(): Promise<void> {
    await this.page.goto('/', { waitUntil: 'domcontentloaded' });
  }

  async gotoDetails(productId: string): Promise<void> {
    await this.page.goto(`/index.php?cl=details&anid=${productId}`, {
      waitUntil: 'domcontentloaded',
    });
  }

  // ── search ──────────────────────────────────────────────────────────

  async search(term: string): Promise<void> {
    await this.page.locator('#searchParam').fill(term);
    await this.page.locator('#searchSubmit').click();
  }

  /** Product tiles in the search/category result list. */
  get resultTiles(): Locator {
    return this.page.locator('.component__productbox');
  }

  resultLink(title: string): Locator {
    return this.resultTiles.locator('a.component__productbox-title', { hasText: title }).first();
  }

  // ── details page ────────────────────────────────────────────────────

  get detailsTitle(): Locator {
    return this.page.locator('h1.details__title');
  }

  /** Formatted main price of the product (e.g. "9,00 €"). */
  get detailsPrice(): Locator {
    return this.page.locator('.details__price-main');
  }

  get addToBasketButton(): Locator {
    return this.page.locator('form.js-oxProductForm button.component__tobasket-submit');
  }

  async addToBasket(): Promise<void> {
    await this.addToBasketButton.click();
  }

  // ── mini basket (header) ────────────────────────────────────────────

  get miniBasketButton(): Locator {
    return this.page.locator('button.header__actions-cart');
  }

  /** Item counter badge on the header basket button. */
  get miniBasketCount(): Locator {
    return this.miniBasketButton.locator('.badge-counter');
  }

  get miniBasketPanel(): Locator {
    return this.page.locator('#offcanvas__basket');
  }

  get miniBasketItems(): Locator {
    return this.miniBasketPanel.locator('.component__basketarticle');
  }

  /** Trash button of a mini basket item. */
  miniBasketRemoveButton(index: number): Locator {
    return this.miniBasketItems.nth(index).locator('button[data-js="remove-from-basket"]');
  }
}
