import type { Page } from '@playwright/test';
import { test, expect } from '../../../fixtures';
import type { DbClient } from '../../../fixtures';
import { AccountPage } from '../../../pages/storefront/account/AccountPage';
import { CatalogPage } from '../../../pages/storefront/catalog/CatalogPage';
import { AddressFormPage } from '../../../pages/storefront/checkout/AddressFormPage';
import { DEMO_PRODUCT, TEST_ADDRESS, uniqueEmail } from '../../../helpers/shop-data';

/**
 * Address forms of o3-theme: registration, checkout address step (guest,
 * registration and logged-in) and the account address page.
 *
 * - Street and city carry `pattern` rules that refuse what cannot be an
 *   address value: a city without a letter, a street that is neither a letter
 *   nor two characters. `widget/validate.js` refuses a ZIP only next to a city
 *   that fails and only with fewer than two digits: a ZIP and city typed into
 *   each other's field — which PayPal refuses at payment with a generic
 *   error — turn both red. A ZIP alone is never refused (some countries'
 *   postcodes have fewer than two digits), unless it is required and blank. The
 *   script stops the submit, shows the hints and puts the cursor into the first
 *   failing field, opening a closed editor or panel around it first.
 * - The delivery fields sit in the fieldset `#user__shippingaddress-fields`,
 *   disabled while "use billing address as shipping address" is ticked
 *   (`widget/shippingaddress.js`): they are neither validated nor sent then,
 *   as the server ignores them. Before, hidden empty "new address" fields
 *   blocked the submit without a word. Child themes with the former markup
 *   (no fieldset) keep working.
 * - What the customer typed survives the browser's Back.
 * - The account address page loads `validate.js` like the checkout step.
 */

const GERMANY = 'a7c40f631fc920687.20179984';
const PASSWORD = 'Sup3r-secret-pw';

/** A real delivery address; street "B" (as in Mannheim) is the shortest the rules accept. */
const DELIVERY = { firstName: 'Max', lastName: 'Muster', street: 'B', streetNo: '7', zip: '68161', city: 'Mannheim' };
const DELIVERY_ROW = { OXSTREET: 'B', OXZIP: '68161', OXCITY: 'Mannheim', OXCOUNTRYID: GERMANY };
const savedRow = (city: string) => ({
  OXSTREET: TEST_ADDRESS.street,
  OXZIP: TEST_ADDRESS.zip,
  OXCITY: city,
  OXCOUNTRYID: GERMANY,
});

test.describe('address forms — street, ZIP and city checks and the delivery fieldset', () => {
  const emails: string[] = [];

  test.afterAll(async ({ db }) => {
    for (const email of emails) {
      await db.deleteCustomerByEmail(email);
    }
  });

  function newEmail(name: string): string {
    const email = uniqueEmail(`address-forms-${name}`);
    emails.push(email);
    return email;
  }

  async function registerCustomer(page: Page): Promise<string> {
    const email = newEmail('customer');
    const account = new AccountPage(page);
    await account.register({ email, password: PASSWORD, ...TEST_ADDRESS });
    await account.gotoAccount();
    await expect(account.logoutLink).toBeVisible();
    return email;
  }

  async function userIdOf(db: DbClient, email: string): Promise<string> {
    const userId = await db.findUserIdByEmail(email);
    if (!userId) {
      throw new Error(`Customer ${email} not found`);
    }
    return userId;
  }

  async function registerCustomerWithAddresses(
    page: Page,
    db: DbClient,
    cities: string[],
  ): Promise<{ email: string; addressIds: string[] }> {
    const email = await registerCustomer(page);
    const userId = await userIdOf(db, email);
    const addressIds: string[] = [];
    for (const [index, city] of cities.entries()) {
      addressIds.push(await db.seedShippingAddress(userId, { ...TEST_ADDRESS, lastName: `Saved${index}`, city }));
    }
    return { email, addressIds };
  }

  async function savedDeliveryAddresses(db: DbClient, email: string) {
    return db.query<typeof DELIVERY_ROW>(
      `SELECT OXSTREET, OXZIP, OXCITY, OXCOUNTRYID FROM oxaddress WHERE OXUSERID = ? ORDER BY OXCITY`,
      [await userIdOf(db, email)],
    );
  }

  async function billingZipAndCity(db: DbClient, email: string) {
    const [user] = await db.query<{ OXZIP: string; OXCITY: string }>(
      `SELECT OXZIP, OXCITY FROM oxuser WHERE OXUSERNAME = ? AND OXSHOPID = 1`,
      [email],
    );
    return user;
  }

  async function fillBasket(page: Page): Promise<void> {
    const catalog = new CatalogPage(page);
    await catalog.gotoDetails(DEMO_PRODUCT.id);
    await catalog.addToBasket();
    await expect(catalog.miniBasketItems).toHaveCount(1, { timeout: 10_000 });
  }

  /** Basket filled, address step open as guest or with registration, billing address filled. */
  async function openCheckoutAddressForm(
    page: Page,
    email: string,
    kind: 'guest' | 'register' = 'guest',
  ): Promise<AddressFormPage> {
    await fillBasket(page);
    const address = new AddressFormPage(page);
    await address.gotoCheckoutAs(kind);
    await address.fillLogin(email, kind === 'register' ? PASSWORD : undefined);
    await address.billing.fill(TEST_ADDRESS);
    return address;
  }

  /** Checkout address step of a customer with one saved delivery address "Oldtown". */
  async function openCheckoutWithSavedAddress(page: Page, db: DbClient, city = 'Oldtown') {
    const { email, addressIds } = await registerCustomerWithAddresses(page, db, [city]);
    await fillBasket(page);
    const address = new AddressFormPage(page);
    await address.gotoCheckout();
    return { email, address, saved: address.savedAddress(addressIds[0]!), addressId: addressIds[0]! };
  }

  async function openRegistration(page: Page, zip: string, city: string) {
    const email = newEmail('registration');
    const address = new AddressFormPage(page);
    await address.gotoRegister();
    await address.fillLogin(email, PASSWORD);
    await address.billing.fill({ ...TEST_ADDRESS, street: 'Hauptstraße', streetNo: '12', zip, city });
    return { email, address };
  }

  // ── rules ─────────────────────────────────────────────────────────────

  test('P1 the rules pass real address values and refuse values that cannot be one', async ({
    storefrontPage: page,
  }) => {
    const address = new AddressFormPage(page);
    await address.gotoRegister();
    const { city, street } = address.billing;

    // City: one letter of any alphabet ("Y" is a French commune).
    expect(
      await address.wrongPatternResults(city, true, [
        'Köln',
        'Praha-Uhříněves',
        'Łódź',
        'Ærøskøbing',
        'Saint-Étienne',
        "L'Isle-sur-la-Sorgue",
        'Москва',
        '1090 Wien',
        'Y',
      ]),
    ).toEqual([]);
    expect(await address.wrongPatternResults(city, false, ['86150', '06469', '---', '   '])).toEqual([]);
    // Street: one letter or two characters ("A" in Ottoland, "Q3" in Mannheim).
    expect(
      await address.wrongPatternResults(street, true, ['A', 'B', 'Q3', 'B6', 'Hauptstraße', 'Straße 7']),
    ).toEqual([]);
    expect(await address.wrongPatternResults(street, false, ['1', '.', '-', '   '])).toEqual([]);
  });

  test('P1 a ZIP is refused only next to a failing city and with fewer than two digits, or blank while required', async ({
    storefrontPage: page,
  }) => {
    const address = new AddressFormPage(page);
    await address.gotoRegister();
    const { zip, city } = address.billing;

    for (const { zipValue, cityValue, valid } of [
      // Typed into each other's field, or the postcode only in the city field.
      { zipValue: 'Augsburg', cityValue: '86150', valid: false },
      { zipValue: '4', cityValue: '86150', valid: false },
      { zipValue: '', cityValue: '06469', valid: false },
      // The city alone is wrong: the ZIP itself is a postcode (digits of any script).
      { zipValue: '86150', cityValue: '86150', valid: true },
      { zipValue: '١١٥١١', cityValue: '---', valid: true },
      // Real postcodes with fewer than two digits, next to a real city.
      { zipValue: 'FIQQ 1ZZ', cityValue: 'Stanley', valid: true },
      { zipValue: 'HM BX', cityValue: 'Hamilton', valid: true },
      { zipValue: 'Augsburg', cityValue: 'Augsburg', valid: true },
      // Spaces only count as empty, as for the server.
      { zipValue: '   ', cityValue: 'Augsburg', valid: false },
    ]) {
      const pair = `ZIP "${zipValue}" next to city "${cityValue}"`;
      await zip.fill(zipValue);
      await city.fill(cityValue);
      expect(await address.isValid(zip), pair).toBe(valid);
      // The check follows typing in either field.
      await city.fill('');
      await city.fill(cityValue);
      await zip.fill('');
      await zip.fill(zipValue);
      expect(await address.isValid(zip), `${pair}, ZIP typed last`).toBe(valid);
    }

    // Where the ZIP is optional, an empty or blank one is fine.
    await address.makeOptional(zip);
    for (const zipValue of ['', '   ']) {
      await city.fill('Dublin');
      await zip.fill(zipValue);
      expect(await address.isValid(zip), `optional ZIP "${zipValue}"`).toBe(true);
    }
  });

  test('P1 registration, guest checkout, account page and logged-in checkout check street, city and ZIP the same way, each ZIP against its own city', async ({
    storefrontPage: page,
    db,
  }) => {
    const address = new AddressFormPage(page);
    // Billing only (registration).
    await address.gotoRegister();
    const reference = await address.probeRules();
    const street = reference.streetPatterns[0]!;
    const city = reference.cityPatterns[0]!;
    expect(street).not.toBe('(none)');
    expect(city).not.toBe('(none)');

    // Billing + delivery form without saved addresses (guest checkout).
    await openCheckoutAddressForm(page, newEmail('guest-rules'));
    const guest = await address.probeRules();
    // Billing + editor of the selected saved address + "new address" form (account page).
    await registerCustomerWithAddresses(page, db, [TEST_ADDRESS.city]);
    await address.gotoAccountAddress();
    const account = await address.probeRules();
    // The same three in the logged-in checkout address step.
    await fillBasket(page);
    await address.gotoCheckout();
    const checkout = await address.probeRules();

    for (const [name, result, addresses] of [
      ['registration', reference, 1],
      ['guest checkout', guest, 2],
      ['account page', account, 3],
      ['logged-in checkout', checkout, 3],
    ] as const) {
      expect(result, name).toEqual({
        addresses,
        streetPatterns: Array(addresses).fill(street),
        cityPatterns: Array(addresses).fill(city),
        zipFaults: [],
      });
    }
  });

  // ── refused swaps ─────────────────────────────────────────────────────

  test('P0 registration refuses swapped ZIP and city: both hinted, input kept, cursor in ZIP', async ({
    storefrontPage: page,
  }) => {
    const { address } = await openRegistration(page, 'Augsburg', '86150');
    const { zip, city } = address.billing;

    await address.expectSubmitRefused();

    await expect(zip).toBeFocused();
    await address.expectRefusedWithHint(zip, city);
    await address.expectRefusedWithHint(city, zip);
    await expect(zip).toHaveValue('Augsburg');
    await expect(city).toHaveValue('86150');
  });

  test('P0 after a refused swap, correcting only the city keeps the ZIP refused until the ZIP is corrected too', async ({
    storefrontPage: page,
    db,
  }) => {
    const { address, email } = await openRegistration(page, 'Augsburg', '86150');
    const { zip, city } = address.billing;
    await address.expectSubmitRefused();

    // Following the city hint alone would save the town name as ZIP.
    await city.fill('Augsburg');
    await expect(address.hintOf(city)).toBeHidden();
    await address.expectRefusedWithHint(zip, city);
    await address.expectSubmitRefused();
    await expect(zip).toBeFocused();
    await address.expectRefusedWithHint(zip, city);

    // An address lookup script corrects both fields.
    await address.billing.setByScript({ zip: '86150', city: 'Augsburg' });
    await expect(address.hintOf(zip)).toBeHidden();
    expect(await address.isValid(zip)).toBe(true);
    await address.submitAndReload();
    expect(await billingZipAndCity(db, email)).toEqual({ OXZIP: '86150', OXCITY: 'Augsburg' });
  });

  test('P1 after a refused submit, correcting the city frees a real postcode but not a town name', async ({
    storefrontPage: page,
  }) => {
    for (const { zipValue, wrongCity, cityValue, valid } of [
      { zipValue: 'HM BX', wrongCity: '12', cityValue: 'Hamilton', valid: true },
      { zipValue: 'FIQQ 1ZZ', wrongCity: '12', cityValue: 'Stanley', valid: true },
      // Short town names are told by the city, long ones also when spelled differently.
      { zipValue: 'Köln', wrongCity: '50667', cityValue: 'köln', valid: false },
      { zipValue: 'Ulm', wrongCity: '89073', cityValue: 'Ulm-Söflingen', valid: false },
      { zipValue: 'Nachterstedt', wrongCity: '06469', cityValue: 'Nachterstädt', valid: false },
    ]) {
      const { address } = await openRegistration(page, zipValue, wrongCity);
      const { zip, city } = address.billing;
      await address.expectSubmitRefused();
      expect(await address.isValid(zip), `ZIP "${zipValue}" next to "${wrongCity}"`).toBe(false);

      await city.fill(cityValue);
      expect(await address.isValid(zip), `ZIP "${zipValue}" next to "${cityValue}"`).toBe(valid);
      // Typing the same value again changes nothing: a real postcode never traps the customer.
      await zip.fill(zipValue);
      expect(await address.isValid(zip), `ZIP "${zipValue}" typed again`).toBe(valid);
    }

    // An optional ZIP left empty is free again once the city is corrected.
    const { address } = await openRegistration(page, '', '12');
    await address.makeOptional(address.billing.zip);
    await address.expectSubmitRefused();
    await address.billing.city.fill('Dubai');
    expect(await address.isValid(address.billing.zip)).toBe(true);
  });

  test('P0 a required ZIP of spaces only is refused with its hint before it is sent', async ({
    storefrontPage: page,
  }) => {
    const { address } = await openRegistration(page, '   ', 'Augsburg');
    await address.expectSubmitRefused();
    await expect(address.billing.zip).toBeFocused();
    await address.expectRefusedWithHint(address.billing.zip);
  });

  test('P0 account address page checks the form: a swap is refused, cursor in ZIP', async ({
    storefrontPage: page,
  }) => {
    await registerCustomer(page);
    const address = new AddressFormPage(page);
    await address.gotoAccountAddress();
    await address.openBillingEditor();
    const { zip, city, street, streetNo } = address.billing;
    await zip.fill('Nachterstedt');
    await city.fill('06469');

    await address.expectSubmitRefused();

    await expect(zip).toBeFocused();
    await address.expectRefusedWithHint(zip, city);
    await address.expectRefusedWithHint(city, zip);

    // A house number typed into the street field: its hint names the house number field.
    await zip.fill('06469');
    await city.fill('Nachterstedt');
    await street.fill('7');
    await address.expectSubmitRefused();
    await expect(street).toBeFocused();
    await address.expectRefusedWithHint(street, streetNo);
  });

  // ── closed editors and panels ─────────────────────────────────────────

  test('P1 a failing field in the closed billing editor opens the editor and gets the cursor', async ({
    storefrontPage: page,
  }) => {
    await registerCustomer(page);
    const address = new AddressFormPage(page);
    await address.gotoAccountAddress();
    await address.openBillingEditor();
    await address.billing.city.fill('06469');
    await address.closeBillingEditor();

    await address.expectSubmitRefused();

    await expect(address.billing.city).toBeFocused();
    await address.expectRefusedWithHint(address.billing.city);
  });

  test('P1 collapse toggles outside the form or with a target that is no CSS selector: the editor still opens with the cursor in the field', async ({
    storefrontPage: page,
  }) => {
    await registerCustomer(page);
    const address = new AddressFormPage(page);
    await address.gotoAccountAddress();
    await address.openBillingEditor();
    await address.billing.city.fill('06469');
    await address.closeBillingEditor();
    await address.moveBillingToggleBehindBrokenOne();
    const errors: Error[] = [];
    page.on('pageerror', (error) => errors.push(error));

    await address.expectSubmitRefused();

    await expect(address.form).toHaveClass(/\bwas-validated\b/);
    await expect(address.billing.city).toBeFocused();
    await address.expectRefusedWithHint(address.billing.city);
    expect(errors).toEqual([]);
  });

  test('P1 a failing module field in closed panels without a toggle button: the panels open with the cursor in the field', async ({
    storefrontPage: page,
  }) => {
    const { address } = await openRegistration(page, '86150', 'Augsburg');
    const field = await address.addModuleFieldInClosedPanels();

    await address.expectSubmitRefused();

    await expect(field).toBeVisible();
    await expect(field).toBeFocused();
  });

  test('P1 a submit while the billing editor slides open or shut ends with the editor open and the cursor in the field', async ({
    storefrontPage: page,
    db,
  }) => {
    const email = await registerCustomer(page);
    await db.execute(`UPDATE oxuser SET OXCITY = '06469' WHERE OXUSERNAME = ? AND OXSHOPID = 1`, [email]);
    const address = new AddressFormPage(page);
    await address.gotoAccountAddress();
    const { city } = address.billing;

    for (const phase of ['opening', 'closing']) {
      await city.evaluate((input) => (input as HTMLInputElement).blur());
      await expect(city, phase).not.toBeFocused();
      let sliding = false;
      await address.expectSubmitRefused(async () => {
        ({ sliding } = await address.toggleBillingEditorAndSubmit());
      });
      expect(sliding, `${phase}: the submit came while the editor slid`).toBe(true);
      await address.expectEditorOpen(address.billingEditor, phase);
      await expect(city, phase).toBeFocused();
      await address.expectRefusedWithHint(city);
    }
  });

  // ── addresses saved before the check existed ──────────────────────────

  test('P0 ZIP and city swapped in a saved address stop the checkout with both hints; corrected, the order goes on', async ({
    storefrontPage: page,
    db,
  }) => {
    // Nothing is typed, so only the submit can flag both.
    const email = await registerCustomer(page);
    await db.execute(
      `UPDATE oxuser SET OXZIP = 'Nachterstedt', OXCITY = '06469' WHERE OXUSERNAME = ? AND OXSHOPID = 1`,
      [email],
    );
    await fillBasket(page);
    const address = new AddressFormPage(page);
    await address.gotoCheckout();
    const { zip, city } = address.billing;
    await expect(city).toBeHidden();

    await address.expectSubmitRefused();
    await expect(zip).toBeFocused();
    await address.expectRefusedWithHint(zip, city);
    await address.expectRefusedWithHint(city, zip);

    await zip.fill('06469');
    await city.fill('Nachterstedt');
    await address.submitToPayment();
    expect(await billingZipAndCity(db, email)).toEqual({ OXZIP: '06469', OXCITY: 'Nachterstedt' });
  });

  test('P1 a swapped city in the saved delivery address blocks only while that address is used', async ({
    storefrontPage: page,
    db,
  }) => {
    const { address, saved } = await openCheckoutWithSavedAddress(page, db, '06469');
    await address.expectDeliveryInStep(true);

    // Deliver to the saved address: its closed editor opens on the failing city.
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await expect(saved.city).toBeHidden();
    await address.expectSubmitRefused();
    await expect(saved.city).toBeFocused();
    await address.expectRefusedWithHint(saved.city);

    // Deliver to the billing address instead: the unused address does not block.
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(true);
    expect((await address.submitToPayment()).deliveryNames).toEqual([]);
  });

  // ── valid delivery addresses are saved ────────────────────────────────

  test('P0 checkout: a first delivery address passes the checks and is saved', async ({
    storefrontPage: page,
    db,
  }) => {
    const email = await registerCustomer(page);
    await fillBasket(page);
    const address = new AddressFormPage(page);
    await address.gotoCheckout();
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await address.delivery.fill(DELIVERY);

    const post = await address.submitToPayment();
    expect(post.delivery('city')).toEqual(['Mannheim']);
    expect(post.value('blshowshipaddress')).toBe('1');
    expect(await savedDeliveryAddresses(db, email)).toEqual([DELIVERY_ROW]);
  });

  test('P1 account page: another delivery address passes the checks and is saved', async ({
    storefrontPage: page,
    db,
  }) => {
    const { email } = await registerCustomerWithAddresses(page, db, ['Erststadt']);
    const address = new AddressFormPage(page);
    await address.gotoAccountAddress();
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await address.newAddressRadio.check();
    await address.newAddress.fill(DELIVERY);

    const post = await address.submitAndReload();
    expect(post.delivery('city')).toEqual(['Mannheim']);
    await expect(address.errorMessage).toHaveCount(0);
    expect(await savedDeliveryAddresses(db, email)).toEqual([savedRow('Erststadt'), DELIVERY_ROW]);
  });

  // ── "new address", then billing address again ─────────────────────────

  test('P0 checkout: "new address" picked, then the billing address ticked again — the step goes through', async ({
    storefrontPage: page,
    db,
  }) => {
    await registerCustomerWithAddresses(page, db, ['Erststadt', 'Zweitstadt']);
    await fillBasket(page);
    const address = new AddressFormPage(page);
    await address.gotoCheckout();
    await address.expectDeliveryInStep(true);

    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await address.newAddressRadio.check();
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(true);

    const post = await address.submitToPayment();
    expect(post.deliveryNames).toEqual([]);
    expect(post.value('blshowshipaddress')).toBe('0');
  });

  test('P0 account page: "new address" picked, then the billing address ticked again — the save goes through', async ({
    storefrontPage: page,
    db,
  }) => {
    const { email } = await registerCustomerWithAddresses(page, db, ['Erststadt']);
    const address = new AddressFormPage(page);
    await address.gotoAccountAddress();
    await address.toggleUseBilling();
    await address.newAddressRadio.check();
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(true);

    const post = await address.submitAndReload();
    expect(post.deliveryNames).toEqual([]);
    await expect(address.errorMessage).toHaveCount(0);
    await address.expectDeliveryInStep(true);
    expect(await savedDeliveryAddresses(db, email)).toEqual([savedRow('Erststadt')]);
  });

  test('P1 account page: an empty "new address" with the box off is refused with the cursor in it', async ({
    storefrontPage: page,
    db,
  }) => {
    await registerCustomerWithAddresses(page, db, ['Erststadt']);
    const address = new AddressFormPage(page);
    await address.gotoAccountAddress();
    await address.toggleUseBilling();
    await address.newAddressRadio.check();

    await address.expectSubmitRefused();

    await expect(address.focusedField).toBeVisible();
    await expect(address.focusedField).toHaveAttribute('name', /^deladr\[/);
  });

  test('P1 a submit before the page has finished loading sends no unused delivery address', async ({
    storefrontPage: page,
    db,
  }) => {
    await registerCustomerWithAddresses(page, db, ['Oldtown']);
    await fillBasket(page);
    const address = new AddressFormPage(page);
    const served = await address.serveWithStalledImage();
    await address.gotoCheckout();
    expect(served.pages).toBe(1);
    expect(await page.evaluate(() => document.readyState)).toBe('interactive');

    expect((await address.submitToPayment()).deliveryNames).toEqual([]);
  });

  // ── guests and new customers in the checkout ──────────────────────────

  test('P0 guest: box, section and delivery fields stay in step; a delivery swap is refused; ticked, the step goes through', async ({
    storefrontPage: page,
  }) => {
    const address = await openCheckoutAddressForm(page, newEmail('guest'));
    const { zip, city } = address.delivery;
    await address.expectDeliveryInStep(true);

    // Rapid toggling must leave box, section and fieldset in agreement.
    for (let i = 0; i < 6; i++) {
      await address.toggleUseBilling();
    }
    await address.expectDeliveryInStep(true);

    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await expect(address.delivery.disabledFields).toHaveCount(0);
    await address.delivery.fill({ ...DELIVERY, zip: 'Nachterstedt', city: '06469' });

    await address.expectSubmitRefused();
    await expect(zip).toBeFocused();
    await address.expectRefusedWithHint(zip, city);
    await address.expectRefusedWithHint(city, zip);

    await address.toggleUseBilling();
    await address.expectDeliveryInStep(true);
    expect((await address.submitToPayment()).deliveryNames).toEqual([]);
  });

  test('P0 checkout with registration: a delivery swap is refused; corrected, account and delivery address are saved', async ({
    storefrontPage: page,
    db,
  }) => {
    const email = newEmail('checkout-register');
    const address = await openCheckoutAddressForm(page, email, 'register');
    const { zip, city } = address.delivery;
    await address.expectDeliveryInStep(true);

    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await address.delivery.fill({ ...DELIVERY, zip: 'Nachterstedt', city: '06469' });
    await address.expectSubmitRefused();
    await expect(zip).toBeFocused();
    await address.expectRefusedWithHint(zip, city);
    await address.expectRefusedWithHint(city, zip);

    await zip.fill('06469');
    await city.fill('Nachterstedt');
    await expect(address.hintOf(zip)).toBeHidden();
    await expect(address.hintOf(city)).toBeHidden();
    await address.submitToPayment();
    expect(await savedDeliveryAddresses(db, email)).toEqual([
      { ...DELIVERY_ROW, OXZIP: '06469', OXCITY: 'Nachterstedt' },
    ]);
  });

  test('P1 guest shown the form again: the delivery address is kept, usable and sent', async ({
    storefrontPage: page,
    browser,
  }) => {
    // An e-mail address that already has an account makes the shop show the form again.
    const other = await browser.newContext({ locale: 'en-US' });
    const email = await registerCustomer(await other.newPage());
    await other.close();

    const address = await openCheckoutAddressForm(page, email);
    await address.toggleUseBilling();
    await address.delivery.fill(DELIVERY);
    expect((await address.submitAndReload()).delivery('city')).toEqual(['Mannheim']);

    await expect(address.billing.firstName).toBeVisible();
    await address.expectDeliveryInStep(false);
    await expect(address.delivery.disabledFields).toHaveCount(0);

    await address.toggleUseBilling();
    await address.expectDeliveryInStep(true);
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await expect(address.delivery.street).toHaveValue('B');
    await expect(address.delivery.city).toHaveValue('Mannheim');
    await expect(address.delivery.country).toHaveValue(GERMANY);

    // Sent again, the kept delivery address goes with the form.
    const again = await address.submitAndReload();
    expect(again.value('blshowshipaddress')).toBe('1');
    expect({
      street: again.delivery('street'),
      zip: again.delivery('zip'),
      city: again.delivery('city'),
      country: again.delivery('countryid'),
    }).toEqual({ street: ['B'], zip: ['68161'], city: ['Mannheim'], country: [GERMANY] });
  });

  // ── browser Back ──────────────────────────────────────────────────────

  test('P1 back from the basket: section and fields follow the restored box, and the first delivery address typed is kept', async ({
    storefrontPage: page,
  }) => {
    await registerCustomer(page);
    await fillBasket(page);
    const address = new AddressFormPage(page);
    await address.gotoCheckout();
    await address.toggleUseBilling();
    await address.delivery.fill(DELIVERY);

    // The box comes back unticked, which the server-rendered page does not know.
    await address.toBasketAndBack();
    await address.expectDeliveryInStep(false);
    await expect(address.delivery.disabledFields).toHaveCount(0);

    await address.toggleUseBilling();
    await address.expectDeliveryInStep(true);
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    expect((await address.submitToPayment()).delivery('city')).toEqual(['Mannheim']);
  });

  for (const { start, deliveryChosenBefore } of [
    { start: 'first visit of the step', deliveryChosenBefore: false },
    { start: 'delivery to the saved address chosen earlier', deliveryChosenBefore: true },
  ]) {
    test(`P0 back from the basket keeps a typed "new address", and only that address is added (${start})`, async ({
      storefrontPage: page,
      db,
    }) => {
      const { email, address, saved } = await openCheckoutWithSavedAddress(page, db);
      if (deliveryChosenBefore) {
        await address.toggleUseBilling();
        await address.submitToPayment();
        await address.gotoCheckout();
        await address.expectDeliveryInStep(false);
      } else {
        await address.toggleUseBilling();
      }
      await address.newAddressRadio.check();
      await address.newAddress.fill(DELIVERY);

      await address.toBasketAndBack();
      await address.expectDeliveryInStep(false);
      await expect(address.newAddressRadio).toBeChecked();
      await expect(address.newAddress.disabledFields).toHaveCount(0);
      await expect(saved.enabledFields).toHaveCount(0);
      await expect(address.newAddress.zip).toHaveValue('68161');
      await expect(address.newAddress.city).toHaveValue('Mannheim');
      await expect(address.newAddress.country).toHaveValue(GERMANY);

      const post = await address.submitToPayment();
      expect(post.value('oxaddressid')).toBe('-1');
      expect(post.delivery('city')).toEqual(['Mannheim']);
      expect(await savedDeliveryAddresses(db, email)).toEqual([DELIVERY_ROW, savedRow('Oldtown')]);
    });
  }

  test('P0 back from the basket keeps an edit of the saved delivery address, and the edit is saved', async ({
    storefrontPage: page,
    db,
  }) => {
    const { email, address, saved, addressId } = await openCheckoutWithSavedAddress(page, db);
    await address.toggleUseBilling();
    await address.openSavedAddressEditor(addressId);
    await saved.city.fill('Edited');

    await address.toBasketAndBack();
    await address.expectDeliveryInStep(false);
    await expect(saved.city).toHaveValue('Edited');
    await expect(address.newAddress.enabledFields).toHaveCount(0);

    expect((await address.submitToPayment()).delivery('city')).toEqual(['Edited']);
    expect(await savedDeliveryAddresses(db, email)).toEqual([savedRow('Edited')]);
  });

  // ── child themes with the former delivery markup ──────────────────────

  test('P1 former child-theme markup without saved addresses: the delivery address follows the box and is sent', async ({
    storefrontPage: page,
  }) => {
    const served = await new AddressFormPage(page).serveFormerDeliveryMarkup();
    const address = await openCheckoutAddressForm(page, newEmail('former-markup'));
    expect(served.pages).toBeGreaterThan(0);
    await expect(address.deliveryFieldset).toHaveCount(0);

    await expect(address.useBillingBox).toBeChecked();
    await expect(address.deliverySection).toBeHidden();
    await expect(address.delivery.enabledFields).toHaveCount(0);

    await address.toggleUseBilling();
    await expect(address.useBillingBox).not.toHaveAttribute('data-bs-toggle');
    await expect(address.useBillingBox).toHaveAttribute('aria-expanded', 'true');
    await expect(address.deliverySection).toBeVisible();
    await expect(address.delivery.disabledFields).toHaveCount(0);
    await address.delivery.fill(DELIVERY);

    await address.toggleUseBilling();
    await expect(address.deliverySection).toBeHidden();
    await expect(address.delivery.enabledFields).toHaveCount(0);
    await address.toggleUseBilling();
    await expect(address.deliverySection).toBeVisible();
    await expect(address.delivery.disabledFields).toHaveCount(0);

    expect((await address.submitToPayment()).delivery('city')).toEqual(['Mannheim']);
  });

  test('P1 former child-theme markup with a saved address: "new address" and the box work like in the theme', async ({
    storefrontPage: page,
    db,
  }) => {
    await registerCustomerWithAddresses(page, db, ['Oldtown']);
    await fillBasket(page);
    const address = new AddressFormPage(page);
    await address.serveFormerDeliveryMarkup();
    await address.gotoCheckout();
    await expect(address.deliveryFieldset).toHaveCount(0);

    // "New address" picked, then the billing address again: the step goes through.
    await address.toggleUseBilling();
    await address.newAddressRadio.check();
    await address.toggleUseBilling();
    await expect(address.delivery.enabledFields).toHaveCount(0);
    expect((await address.submitToPayment()).delivery('city')).toEqual([]);

    // A field a module disabled stays so; of the two addresses only the new one is sent.
    await address.gotoCheckout();
    await address.toggleUseBilling();
    await address.newAddressRadio.check();
    await address.newAddress.fax.evaluate((input) => {
      (input as HTMLInputElement).disabled = true;
    });
    await address.toggleUseBilling();
    await address.toggleUseBilling();
    await expect(address.newAddress.disabledFields).toHaveCount(1);
    await address.newAddress.fill(DELIVERY);
    const post = await address.submitToPayment();
    expect(post.delivery('city')).toEqual(['Mannheim']);
    expect(post.delivery('fax')).toEqual([]);
  });

  // ── productive shops load the minified scripts ────────────────────────

  test('P1 the minified scripts of productive shops behave the same', async ({ storefrontPage: page }) => {
    const served = await new AddressFormPage(page).serveMinifiedWidgets();
    const address = await openCheckoutAddressForm(page, newEmail('minified'));
    expect([...served].sort()).toEqual(['shippingaddress.min.js', 'validate.min.js']);
    const { zip, city } = address.billing;

    await address.expectDeliveryInStep(true);
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(false);
    await expect(address.delivery.disabledFields).toHaveCount(0);
    await zip.fill('Augsburg');
    await city.fill('86150');
    await address.expectSubmitRefused();
    await expect(zip).toBeFocused();
    await address.expectRefusedWithHint(zip, city);
    await address.expectRefusedWithHint(city, zip);

    await zip.fill(TEST_ADDRESS.zip);
    await city.fill(TEST_ADDRESS.city);
    await address.toggleUseBilling();
    await address.expectDeliveryInStep(true);
    expect((await address.submitToPayment()).deliveryNames).toEqual([]);
  });
});
