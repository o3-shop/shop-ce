import { test, expect } from '../../../fixtures';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { DEMO_PRODUCT } from '../../../helpers/shop-data';

test.describe('catalog: search and product details', () => {
  test('P0 search finds a demo product; details page shows title and price', async ({
    storefrontPage,
  }) => {
    const catalog = new CatalogPage(storefrontPage);

    await catalog.gotoHome();
    await catalog.search(DEMO_PRODUCT.title);
    await expect(catalog.resultLink(DEMO_PRODUCT.title)).toBeVisible();

    await catalog.resultLink(DEMO_PRODUCT.title).click();
    await expect(catalog.detailsTitle).toHaveText(DEMO_PRODUCT.title);
    await expect(catalog.detailsPrice).toContainText(DEMO_PRODUCT.price);
  });

  test('P0 a search without matches lists no products', async ({ storefrontPage }) => {
    const catalog = new CatalogPage(storefrontPage);

    await catalog.gotoHome();
    await catalog.search('zzz-no-such-product-zzz');
    await expect(storefrontPage).toHaveURL(/searchparam=|suche/i);
    await expect(catalog.resultTiles).toHaveCount(0);
  });

  test('P0 adding from the details page updates the mini basket', async ({ storefrontPage }) => {
    const catalog = new CatalogPage(storefrontPage);

    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await expect(catalog.miniBasketCount).toHaveText('0');

    await catalog.addToBasket();
    await expect(catalog.miniBasketCount).toHaveText('1');

    // The offcanvas mini basket opens by itself after the add.
    await expect(catalog.miniBasketPanel).toBeVisible();
    await expect(catalog.miniBasketItems).toHaveCount(1);
    await expect(catalog.miniBasketItems.first()).toContainText(DEMO_PRODUCT.title);
    await expect(catalog.miniBasketItems.first()).toContainText(DEMO_PRODUCT.price);
  });
});
