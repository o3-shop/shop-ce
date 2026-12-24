import { Page, Locator, Request, expect } from '@playwright/test';
import { BaseStorefrontPage } from '../BaseStorefrontPage';

const DEFAULT_COUNTRY_ID = 'a7c40f631fc920687.20179984'; // Germany

export interface AddressInput {
  firstName: string;
  lastName: string;
  street: string;
  streetNo: string;
  zip: string;
  city: string;
  countryId?: string;
}

/** The fields of one address (billing, or one of the delivery forms) inside `root`. */
export class AddressFields {
  constructor(
    readonly root: Locator,
    private readonly prefix: 'invadr[oxuser' | 'deladr[oxaddress',
  ) {}

  private field(name: string): Locator {
    return this.root.locator(`[name="${this.prefix}__ox${name}]"]`);
  }

  get firstName(): Locator {
    return this.field('fname');
  }
  get lastName(): Locator {
    return this.field('lname');
  }
  get street(): Locator {
    return this.field('street');
  }
  get streetNo(): Locator {
    return this.field('streetnr');
  }
  get zip(): Locator {
    return this.field('zip');
  }
  get city(): Locator {
    return this.field('city');
  }
  get country(): Locator {
    return this.field('countryid');
  }
  get fax(): Locator {
    return this.field('fax');
  }

  get enabledFields(): Locator {
    return this.root.locator(`[name^="${this.prefix}"]:enabled`);
  }
  get disabledFields(): Locator {
    return this.root.locator(`[name^="${this.prefix}"]:disabled`);
  }

  async fill(input: AddressInput): Promise<void> {
    await this.firstName.fill(input.firstName);
    await this.lastName.fill(input.lastName);
    await this.street.fill(input.street);
    await this.streetNo.fill(input.streetNo);
    await this.zip.fill(input.zip);
    await this.city.fill(input.city);
    await this.country.selectOption(input.countryId ?? DEFAULT_COUNTRY_ID);
  }

  /** Set fields the way an address lookup script does: value plus `change`, no typing. */
  async setByScript(values: { zip: string; city: string }): Promise<void> {
    for (const [input, value] of [
      [this.zip, values.zip],
      [this.city, values.city],
    ] as const) {
      await input.evaluate((element, text) => {
        (element as HTMLInputElement).value = text;
        element.dispatchEvent(new Event('change', { bubbles: true }));
      }, value);
    }
  }
}

/** POST of an address form, as sent by the browser. */
export class AddressPost {
  private readonly params: URLSearchParams;

  constructor(request: Request) {
    this.params = new URLSearchParams(request.postData() ?? '');
  }

  /** All of these forms send the billing fields. */
  static matches(request: Request): boolean {
    return (
      request.method() === 'POST' && new URLSearchParams(request.postData() ?? '').has('invadr[oxuser__oxfname]')
    );
  }

  /** Last value of a field (hidden default first, checkbox after it). */
  value(name: string): string | undefined {
    return this.params.getAll(name).at(-1);
  }

  /** Every value sent for a delivery field; more than one means two addresses were sent. */
  delivery(field: string): string[] {
    return this.params.getAll(`deladr[oxaddress__ox${field}]`);
  }

  /** Names of all delivery fields sent, the address choice (`oxaddressid`) included. */
  get deliveryNames(): string[] {
    return [...new Set(this.params.keys())].filter((name) => name.startsWith('deladr[') || name === 'oxaddressid');
  }
}

type SubmitState = { __addressSubmit?: 'refused' | 'sent' };

/**
 * POM for the address form of o3-theme (`form[name="order"]`): registration
 * (cl=register), checkout address step (cl=user) as guest, new or logged-in
 * customer, and the account address page (cl=account_user). All of them share
 * the billing and delivery fieldsets and the widgets `validate.js` and
 * `shippingaddress.js`.
 */
export class AddressFormPage extends BaseStorefrontPage {
  constructor(page: Page) {
    super(page);
  }

  // ── navigation ──────────────────────────────────────────────────────

  async gotoRegister(): Promise<void> {
    await this.page.goto('/index.php?cl=register', { waitUntil: 'domcontentloaded' });
  }

  async gotoAccountAddress(): Promise<void> {
    await this.page.goto('/index.php?cl=account_user', { waitUntil: 'domcontentloaded' });
  }

  async gotoCheckout(): Promise<void> {
    await this.page.goto('/index.php?cl=user', { waitUntil: 'domcontentloaded' });
  }

  /**
   * Checkout address step of a visitor who is not logged in: `guest` ("without
   * registration", option 1) or `register` ("open account", option 3).
   */
  async gotoCheckoutAs(kind: 'guest' | 'register'): Promise<void> {
    await this.gotoCheckout();
    await Promise.all([
      this.page.waitForNavigation({ waitUntil: 'load' }),
      this.page
        .locator(`form input[name="option"][value="${kind === 'guest' ? 1 : 3}"]`)
        .first()
        .evaluate((input) => (input as HTMLInputElement).form?.submit()),
    ]);
  }

  /** Leave the checkout for the basket and come back with the browser's Back. */
  async toBasketAndBack(): Promise<void> {
    await this.page.goto('/index.php?cl=basket', { waitUntil: 'domcontentloaded' });
    await this.page.goBack({ waitUntil: 'load' });
    await expect(this.page).toHaveURL(/cl=user/);
  }

  // ── form ────────────────────────────────────────────────────────────

  get form(): Locator {
    return this.page.locator('form[name="order"]');
  }

  /** "Save" of registration and account page, "next" of the checkout step. */
  get submitButton(): Locator {
    return this.form.locator('#accUserSaveTop, button[name="userform"]');
  }

  get errorMessage(): Locator {
    return this.page.locator('.alert-danger');
  }

  get focusedField(): Locator {
    return this.page.locator(':focus');
  }

  async fillLogin(email: string, password?: string): Promise<void> {
    await this.form.locator('input[name="lgn_usr"]').fill(email);
    if (password !== undefined) {
      await this.form.locator('#userPassword').fill(password);
      await this.form.locator('#userPasswordConfirm').fill(password);
    }
  }

  // ── billing address ─────────────────────────────────────────────────

  get billing(): AddressFields {
    return new AddressFields(this.form, 'invadr[oxuser');
  }

  /** Closed at first where the customer already has a billing address. */
  get billingEditor(): Locator {
    return this.form.locator('#user__billingaddress-form');
  }

  get billingEditButton(): Locator {
    return this.form.locator('.user__billingaddress .btn-edit');
  }

  async openBillingEditor(): Promise<void> {
    await this.billingEditButton.click();
    await this.expectEditorOpen(this.billingEditor);
  }

  async closeBillingEditor(): Promise<void> {
    await this.billingEditButton.click();
    await expect(this.billing.city).toBeHidden();
  }

  /** Toggle the billing editor and submit in the same task, so the submit lands mid-slide. */
  async toggleBillingEditorAndSubmit(): Promise<{ sliding: boolean }> {
    return this.form.evaluate((element) => {
      const form = element as HTMLFormElement;
      form.querySelector<HTMLButtonElement>('.user__billingaddress .btn-edit')!.click();
      const sliding = form.querySelector('#user__billingaddress-form')!.classList.contains('collapsing');
      form.requestSubmit(form.querySelector<HTMLButtonElement>('#accUserSaveTop'));
      return { sliding };
    });
  }

  async expectEditorOpen(editor: Locator, message?: string): Promise<void> {
    await expect(editor, message).toHaveClass(/\bshow\b/);
    await expect(editor, message).not.toHaveClass(/\bcollapsing\b/);
  }

  // ── delivery address ────────────────────────────────────────────────

  /** Checkbox "use billing address as shipping address". */
  get useBillingBox(): Locator {
    return this.form.locator('#user__shippingaddress-chance');
  }

  get deliverySection(): Locator {
    return this.form.locator('#user__shippingaddress-change');
  }

  get deliveryFieldset(): Locator {
    return this.form.locator('#user__shippingaddress-fields');
  }

  /** Delivery form of a customer without saved addresses (or all delivery forms together). */
  get delivery(): AddressFields {
    return new AddressFields(this.deliverySection, 'deladr[oxaddress');
  }

  get newAddressRadio(): Locator {
    return this.form.locator('#address_new');
  }

  /** Form of the "new delivery address" radio, shown next to saved addresses. */
  get newAddress(): AddressFields {
    return new AddressFields(
      this.form.locator('label[for="address_new"] .user__shippingaddress-form'),
      'deladr[oxaddress',
    );
  }

  /** Editor of the selected saved delivery address. */
  savedAddress(addressId: string): AddressFields {
    return new AddressFields(this.form.locator(`#user__shippingaddress-form_${addressId}`), 'deladr[oxaddress');
  }

  async openSavedAddressEditor(addressId: string): Promise<void> {
    await this.form.locator(`button[data-bs-target*="#user__shippingaddress-form_${addressId}"]`).click();
    await this.expectEditorOpen(this.savedAddress(addressId).root);
  }

  async toggleUseBilling(): Promise<void> {
    await this.form.locator('label[for="user__shippingaddress-chance"]').click();
  }

  /** Box, delivery section and fieldset agree. */
  async expectDeliveryInStep(useBilling: boolean): Promise<void> {
    if (useBilling) {
      await expect(this.useBillingBox).toBeChecked();
      await expect(this.deliverySection).toBeHidden();
    } else {
      await expect(this.useBillingBox).not.toBeChecked();
      await expect(this.deliverySection).toBeVisible();
    }
    await expect(this.deliveryFieldset).toHaveJSProperty('disabled', useBilling);
    await expect(this.useBillingBox).toHaveAttribute('aria-expanded', String(!useBilling));
  }

  // ── submit ──────────────────────────────────────────────────────────

  async submit(): Promise<void> {
    await this.submitButton.click();
  }

  /** Submit, wait for the page that answers and return what was sent. */
  async submitAndReload(): Promise<AddressPost> {
    const [request] = await Promise.all([
      this.page.waitForRequest((candidate) => AddressPost.matches(candidate)),
      this.page.waitForNavigation({ waitUntil: 'load' }),
      this.submit(),
    ]);
    return new AddressPost(request);
  }

  /** Submit the checkout address step, land on the payment step and return what was sent. */
  async submitToPayment(): Promise<AddressPost> {
    const [request] = await Promise.all([
      this.page.waitForRequest((candidate) => AddressPost.matches(candidate)),
      this.submit(),
    ]);
    await this.page.locator('form.payment__payments').waitFor();
    return new AddressPost(request);
  }

  /**
   * Submit and expect the browser-side check to refuse it. A listener added
   * after `validate.js` reads whether that script prevented the submit; a sent
   * form navigates away and never reports "refused".
   */
  async expectSubmitRefused(submit: () => Promise<unknown> = () => this.submit()): Promise<void> {
    await this.form.evaluate((element) => {
      delete (window as SubmitState).__addressSubmit;
      element.addEventListener(
        'submit',
        (event) => {
          (window as SubmitState).__addressSubmit = event.defaultPrevented ? 'refused' : 'sent';
        },
        { once: true },
      );
    });
    await submit();
    await expect
      .poll(() => this.page.evaluate(() => (window as SubmitState).__addressSubmit))
      .toBe('refused');
  }

  // ── hints ───────────────────────────────────────────────────────────

  /** The hint rendered next to an address input. */
  hintOf(input: Locator): Locator {
    return input.locator('xpath=following-sibling::div[contains(@class, "invalid-feedback")][1]');
  }

  async isValid(input: Locator): Promise<boolean> {
    return input.evaluate((element) => (element as HTMLInputElement).validity.valid);
  }

  /**
   * The input is refused with its hint shown. With `belongsIn`, the hint names
   * that field by its label, in quotes ("… belongs in the "ZIP CODE" field."):
   * the customer learns where the value goes, not only that it is wrong.
   */
  async expectRefusedWithHint(input: Locator, belongsIn?: Locator): Promise<void> {
    await expect(input).toBeVisible();
    expect(await this.isValid(input)).toBe(false);
    await expect(this.hintOf(input)).toBeVisible();
    await expect(this.hintOf(input)).not.toHaveText('');
    if (belongsIn) {
      const label = (await belongsIn.locator('xpath=following-sibling::label[1]').innerText()).replace(/\*\s*$/, '').trim();
      expect(label).not.toBe('');
      const quoted = new RegExp(`[„"]${label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}[“"]`, 'i');
      await expect(this.hintOf(input)).toHaveText(quoted);
    }
  }

  // ── rules ───────────────────────────────────────────────────────────

  /** Values whose `pattern` result differs from `valid`; empty when all are as expected. */
  async wrongPatternResults(input: Locator, valid: boolean, values: string[]): Promise<string[]> {
    return input.evaluate(
      (element, { valid, values }) => {
        const field = element as HTMLInputElement;
        return values.filter((value) => {
          field.value = value;
          return field.validity.patternMismatch === valid;
        });
      },
      { valid, values },
    );
  }

  /**
   * Probe every address of the page: the patterns of its street and city, and
   * whether a failing city refuses the ZIP of its own address only. Enables all
   * fields first, as disabled ones are not checked; reload before going on.
   */
  async probeRules(): Promise<{ addresses: number; streetPatterns: string[]; cityPatterns: string[]; zipFaults: string[] }> {
    return this.page.evaluate(() => {
      document
        .querySelectorAll<HTMLFieldSetElement | HTMLInputElement | HTMLSelectElement>('fieldset, input, select')
        .forEach((control) => {
          control.disabled = false;
        });
      const all = (field: string) => [...document.querySelectorAll<HTMLInputElement>(`input[name$="__ox${field}]"]`)];
      const patterns = (field: string) => all(field).map((input) => input.getAttribute('pattern') ?? '(none)');
      const set = (input: HTMLInputElement, value: string) => {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
      };
      // ZIP and city of one address come in this order in every form.
      const zips = all('zip');
      const cities = all('city');
      const zipFaults: string[] = [];
      zips.forEach((zip, k) => {
        cities.forEach((city) => set(city, 'Augsburg'));
        zips.forEach((other) => set(other, 'Augsburg'));
        set(cities[k]!, '86150');
        zips.forEach((other, i) => {
          if (other.validity.customError !== (i === k)) {
            zipFaults.push(`city ${k} failing: zip ${i} ${i === k ? 'accepted' : 'refused'}`);
          }
        });
        set(zip, 'HM BX');
        set(cities[k]!, 'Hamilton');
        if (!zip.validity.valid) {
          zipFaults.push(`zip ${k} refuses "HM BX"`);
        }
      });
      return {
        addresses: zips.length === cities.length ? zips.length : -1,
        streetPatterns: patterns('street'),
        cityPatterns: patterns('city'),
        zipFaults,
      };
    });
  }

  /** Make a field optional, as a shop does by taking it off its list of required fields. */
  async makeOptional(input: Locator): Promise<void> {
    await input.evaluate((element) => {
      (element as HTMLInputElement).required = false;
    });
  }

  // ── markup of modules, child themes and productive shops ────────────

  /**
   * Module or CMS markup: a collapse toggle whose target is no CSS selector
   * (Bootstrap copes, `querySelectorAll` throws), and the billing editor's own
   * toggle moved out of the form.
   */
  async moveBillingToggleBehindBrokenOne(): Promise<void> {
    await this.page.evaluate(() => {
      const broken = document.createElement('button');
      broken.type = 'button';
      broken.dataset.bsToggle = 'collapse';
      broken.dataset.bsTarget = '#';
      document.body.prepend(broken);
      broken.after(document.querySelector('.user__billingaddress .btn-edit')!);
    });
    await expect(this.billingEditButton).toHaveCount(0);
  }

  /** A module's required field inside two nested closed panels that have no toggle button. */
  async addModuleFieldInClosedPanels(): Promise<Locator> {
    await this.form.evaluate((form) => {
      form.insertAdjacentHTML(
        'afterbegin',
        '<div class="collapse"><div class="collapse"><input type="text" name="module_field" required></div></div>',
      );
    });
    const field = this.form.locator('input[name="module_field"]');
    await expect(field).toBeHidden();
    return field;
  }

  private async rewriteAddressPages(rewrite: (html: string) => string): Promise<{ pages: number }> {
    const rewritten = { pages: 0 };
    await this.page.route('**/*', async (route) => {
      if (route.request().resourceType() !== 'document') {
        return route.fallback();
      }
      const response = await route.fetch();
      const html = await response.text();
      if (!html.includes('id="user__shippingaddress-fields"')) {
        return route.fulfill({ response, body: html });
      }
      rewritten.pages++;
      return route.fulfill({ response, body: rewrite(html) });
    });
    return rewritten;
  }

  /**
   * Serve the pages as a child theme with an older copy of
   * form/fieldset/user_shipping does: no fieldset id, the fields of the form
   * without saved addresses disabled one by one (that of the "new address" form
   * are in either version), and the Bootstrap collapse toggle on the checkbox.
   */
  async serveFormerDeliveryMarkup(): Promise<{ pages: number }> {
    return this.rewriteAddressPages((html) => {
      const hasSavedAddresses = html.includes('id="address_new"');
      const former = html
        .replace(/<fieldset id="user__shippingaddress-fields"[^>]*>/, '<fieldset class="former-delivery">')
        .replace(/(id="user__shippingaddress-chance"[^>]*?) aria-expanded="[a-z]+"/, '$1')
        .replace(
          /id="user__shippingaddress-chance"/,
          '$& data-bs-toggle="collapse" data-bs-target="#user__shippingaddress-change"',
        );
      return hasSavedAddresses ? former : former.replace(/<(input|select)\b(?=[^>]*\bname="deladr\[)/g, '<$1 disabled');
    });
  }

  /** Keep the pages from finishing to load (`load`, `pageshow`): an image that never arrives. */
  async serveWithStalledImage(): Promise<{ pages: number }> {
    await this.page.route('**/stalled-image.png', () => {
      // Never answered; the request ends with the page.
    });
    return this.rewriteAddressPages((html) => html.replace('</body>', '<img src="/stalled-image.png" alt=""></body>'));
  }

  /**
   * Serve the minified widgets productive shops include (committed build
   * output). Switching the shop to productive mode instead would also change
   * unrelated behaviour (e.g. it refuses to run with `setup/`).
   */
  async serveMinifiedWidgets(): Promise<Set<string>> {
    const served = new Set<string>();
    await this.page.route(/\/js\/widget\/(validate|shippingaddress)(\.min)?\.js(\?|$)/, async (route) => {
      const url = route.request().url().replace(/(\.min)?\.js(\?|$)/, '.min.js$2');
      served.add(new URL(url).pathname.replace(/^.*\/js\/widget\//, ''));
      await route.continue({ url });
    });
    return served;
  }
}
