import { setTimeout as sleep } from 'node:timers/promises';
import { Page } from '@playwright/test';
import { test, expect } from '../../../fixtures';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { OrderPage } from '../../../pages/storefront/checkout/OrderPage';
import { DEMO_PRODUCT, SECOND_DEMO_PRODUCT } from '../../../helpers/shop-data';

/**
 * Regression coverage for issue #315: Enter in a basket quantity field must
 * submit a quantity update, and an article must only be removed by its own
 * trash button. Two different articles make a wrong-row removal visible.
 */
const BOTH_TITLES = [DEMO_PRODUCT.title, SECOND_DEMO_PRODUCT.title];

/** Adds the products from their details pages; the mini basket stays open. */
async function addToBasket(page: Page, products: ReadonlyArray<{ id: string }>): Promise<CatalogPage> {
  const catalog = new CatalogPage(page);
  for (const [index, product] of products.entries()) {
    await catalog.gotoDetails(product.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(index + 1);
  }
  return catalog;
}

async function gotoBasketWith(page: Page, products: ReadonlyArray<{ id: string }>): Promise<OrderPage> {
  await addToBasket(page, products);
  const order = new OrderPage(page);
  await order.gotoBasket();
  await expect(order.basketRows).toHaveCount(products.length);
  return order;
}

/**
 * Collects the form submissions the page sends from now on. A request is seen
 * as soon as it is sent, independent of how long its response takes.
 */
function watchSubmissions(page: Page): string[] {
  const submissions: string[] = [];
  page.on('request', (request) => {
    if (request.isNavigationRequest() && request.method() === 'POST') {
      submissions.push(request.url());
    }
  });
  return submissions;
}

test.describe('issue #315 — Enter in a basket quantity field', () => {
  test('P0 saves the changed quantity and keeps every row', async ({ storefrontPage }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);

    await order.setQuantityAndPressEnter(1, 4);

    await expect(order.basketRowTitles).toHaveText(BOTH_TITLES);
    await expect(order.basketQuantityInput(1)).toHaveValue('4');
  });

  test('P0 submits by itself, without the quantity debounce', async ({ storefrontPage }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);

    // No input event before Enter, so no debounced update is pending: only the
    // Enter handler can submit. Unfixed, Enter clicked row 0's trash button.
    await order.pressQuantityEnter(1);

    await expect(order.basketRowTitles).toHaveText(BOTH_TITLES);
  });

  test('P0 keeps the only article, also after a reload', async ({ storefrontPage }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT]);

    await order.setQuantityAndPressEnter(0, 3);
    await order.gotoBasket();

    await expect(order.basketRowTitles).toHaveText([DEMO_PRODUCT.title]);
    await expect(order.basketQuantityInput(0)).toHaveValue('3');
  });

  test('P1 submits nothing for an empty quantity', async ({ storefrontPage }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);
    const submissions = watchSubmissions(storefrontPage);

    await order.basketQuantityInput(1).fill('');
    await order.basketQuantityInput(1).press('Enter');

    // 800 ms is longer than the 500 ms quantity debounce.
    await storefrontPage.waitForTimeout(800);
    expect(submissions).toEqual([]);
    await expect(order.basketRowTitles).toHaveText(BOTH_TITLES);
  });

  test('P1 an emptied field holds other updates back until it has a value again', async ({
    storefrontPage,
  }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);
    const submissions = watchSubmissions(storefrontPage);

    // The change in row 0 would be sent after the debounce, but row 1 is empty:
    // nothing goes out, so the page does not reload under the shopper.
    await order.basketQuantityInput(0).fill('3');
    await order.basketQuantityInput(1).fill('');
    await storefrontPage.waitForTimeout(800);
    expect(submissions).toEqual([]);

    // Row 0's change goes out with the next valid update.
    await order.setQuantityAndPressEnter(1, 2);

    await expect(order.basketRowTitles).toHaveText(BOTH_TITLES);
    await expect(order.basketQuantityInput(0)).toHaveValue('3');
    await expect(order.basketQuantityInput(1)).toHaveValue('2');
  });

  test('P1 deleting digits does not submit the amounts on the way to an empty field', async ({
    storefrontPage,
  }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT]);
    const input = order.basketQuantityInput(0);
    const submissions = watchSubmissions(storefrontPage);

    // "12" -> "1" -> "": neither "12", "1" nor the empty amount may be sent
    // while the shopper is still typing.
    await input.fill('12');
    await input.press('Backspace');
    await input.press('Backspace');
    await storefrontPage.waitForTimeout(800);
    expect(submissions).toEqual([]);

    await order.setQuantityAndPressEnter(0, 7);

    await expect(order.basketQuantityInput(0)).toHaveValue('7');
  });
});

test.describe('issue #315 — removing a basket article', () => {
  test('P0 the trash button removes only its own row', async ({ storefrontPage }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);

    await order.removeRow(1);

    await expect(order.basketRowTitles).toHaveText([DEMO_PRODUCT.title]);
  });

  test('P0 the mini basket trash button removes only its own article', async ({ storefrontPage }) => {
    const catalog = await addToBasket(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);
    const order = new OrderPage(storefrontPage);
    await expect(catalog.miniBasketPanel).toBeVisible();

    await catalog.miniBasketRemoveButton(1).click();

    // The mini basket form posts to the basket page.
    await expect(order.basketRowTitles).toHaveText([DEMO_PRODUCT.title]);
  });

  test('P1 removing right after a quantity change removes the article', async ({ storefrontPage }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);
    // Slow basket responses down, so the 500 ms debounce of the quantity change
    // would fire while the removal is still loading and replace it.
    await storefrontPage.route('**/index.php*', async (route) => {
      if (route.request().method() === 'POST') {
        await sleep(1_500);
      }
      await route.continue();
    });

    await order.basketQuantityInput(1).fill('3');
    await order.removeRow(1);

    await expect(order.basketRowTitles).toHaveText([DEMO_PRODUCT.title]);
  });

  test('P1 a removal stopped while loading is not sent with the next update', async ({
    storefrontPage,
  }) => {
    const order = await gotoBasketWith(storefrontPage, [DEMO_PRODUCT, SECOND_DEMO_PRODUCT]);

    // Cancel the removal request before it is answered, as when the shopper
    // stops the page load: the basket page stays. Later requests go through.
    let removalCancelled = false;
    await storefrontPage.route('**/index.php*', async (route) => {
      if (route.request().method() === 'POST' && !removalCancelled) {
        removalCancelled = true;
        await route.abort('aborted');
        return;
      }
      await route.continue();
    });

    const cancelled = storefrontPage.waitForEvent('requestfailed');
    await order.basketRemoveButton(1).click();
    await cancelled;
    await order.setQuantityAndPressEnter(0, 2);

    await expect(order.basketRowTitles).toHaveText(BOTH_TITLES);
    await expect(order.basketQuantityInput(0)).toHaveValue('2');
  });
});
