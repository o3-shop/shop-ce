/** Demo-data constants shared by the core-flow specs. */
export const DEMO_PRODUCT = {
  id: '01c9499c21914ae7de1b2412ea4b019f',
  /** English title — the storefront follows the browser locale (en-US, see fixtures/auth.ts). */
  title: 'Go Home Penguin',
  /** Formatted gross price (EUR formatting does not depend on the storefront language). */
  price: '9,00 €',
} as const;

/** A second demo product, for specs that need two different basket rows. */
export const SECOND_DEMO_PRODUCT = {
  id: '2b1e89a1794c231af95c49283c3fa377',
  title: 'Fox No. 6',
} as const;

/** Payment method that needs no external service ("Vorauskasse"). */
export const PREPAYMENT_ID = 'oxidpayadvance';

/** Unique, throw-away e-mail so specs never collide across runs. */
export const uniqueEmail = (prefix: string): string =>
  `${prefix}-${Date.now()}-${Math.floor(Math.random() * 1e6)}@example.test`;

export const TEST_ADDRESS = {
  firstName: 'Erika',
  lastName: 'Mustermann',
  street: 'Musterstraße',
  streetNo: '1',
  zip: '12345',
  city: 'Musterstadt',
} as const;

/** Parse a German-formatted price ("1.234,50 €") into a number. */
export const parsePrice = (text: string | null): number =>
  Number((text ?? '').replace(/[^\d,]/g, '').replace(',', '.'));
