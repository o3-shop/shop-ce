import mysql, { Pool, RowDataPacket } from 'mysql2/promise';

export interface DbConfig {
  host: string;
  port: number;
  user: string;
  password: string;
  database: string;
}

export const DEFAULT_DB_CONFIG: DbConfig = {
  host: process.env.DB_HOST ?? '127.0.0.1',
  port: Number(process.env.DB_PORT ?? 3306),
  user: process.env.DB_USER ?? 'root',
  password: process.env.DB_PASS ?? 'supersecret',
  database: process.env.DB_NAME ?? 'o3shop',
};

export class DbClient {
  private readonly pool: Pool;

  constructor(config: DbConfig = DEFAULT_DB_CONFIG) {
    this.pool = mysql.createPool({
      ...config,
      waitForConnections: true,
      connectionLimit: 5,
      queueLimit: 0,
    });
  }

  async query<T = RowDataPacket>(sql: string, params: unknown[] = []): Promise<T[]> {
    const [rows] = await this.pool.query<RowDataPacket[]>(sql, params);
    return rows as T[];
  }

  async execute(sql: string, params: unknown[] = []): Promise<void> {
    await this.pool.execute(sql, params);
  }

  async close(): Promise<void> {
    await this.pool.end();
  }

  /**
   * Insert a synthetic revocation row for tests that need pre-existing
   * data. Caller is responsible for cleaning up via `deleteRevocation`.
   */
  async seedRevocation(input: {
    oxid?: string;
    shopId?: number;
    lang?: number;
    name: string;
    orderIdent: string;
    email: string;
    freeText?: string;
    submittedAt?: Date;
    sendFailed?: boolean;
  }): Promise<string> {
    const oxid = input.oxid ?? cryptoRandom();
    const submittedAt = input.submittedAt ?? new Date();
    await this.execute(
      `INSERT INTO o3revocation
         (OXID, OXSHOPID, OXLANG, OXSUBMITTED, OXNAME, OXORDERIDENT, OXEMAIL, OXFREETEXT, OXSENDFAILED)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        oxid,
        input.shopId ?? 1,
        input.lang ?? 0,
        submittedAt,
        input.name,
        input.orderIdent,
        input.email,
        input.freeText ?? null,
        input.sendFailed ? 1 : 0,
      ],
    );
    return oxid;
  }

  async findRevocationByOrderIdent(orderIdent: string): Promise<string | null> {
    const rows = await this.query<{ OXID: string }>(
      `SELECT OXID FROM o3revocation WHERE OXORDERIDENT = ? ORDER BY OXSUBMITTED DESC LIMIT 1`,
      [orderIdent],
    );
    return rows[0]?.OXID ?? null;
  }

  async readRevocationFlags(oxid: string): Promise<{ sendFailed: number; submitted: Date } | null> {
    const rows = await this.query<{ OXSENDFAILED: number; OXSUBMITTED: Date }>(
      `SELECT OXSENDFAILED, OXSUBMITTED FROM o3revocation WHERE OXID = ? LIMIT 1`,
      [oxid],
    );
    const row = rows[0];
    if (!row) return null;
    return { sendFailed: row.OXSENDFAILED, submitted: row.OXSUBMITTED };
  }

  async deleteRevocation(oxid: string): Promise<void> {
    await this.execute(`DELETE FROM o3revocation WHERE OXID = ?`, [oxid]);
  }

  async revocationExists(oxid: string): Promise<boolean> {
    const rows = await this.query<{ c: number }>(
      `SELECT COUNT(*) AS c FROM o3revocation WHERE OXID = ?`,
      [oxid],
    );
    return (rows[0]?.c ?? 0) > 0;
  }

  // ───────────────────────────────────────────────────────────────────────
  // oxobject2payment — shipping sets offered on the payment step.
  //
  // A shipping set is only offered when a payment method is assigned to it.
  // The demo UPS sets only carry the credit card payment, which the 2.0
  // demo data does not contain, so specs that need a choice of shipping sets assign
  // prepayment to them and remove the assignment afterwards.
  // ───────────────────────────────────────────────────────────────────────

  async assignPaymentToDeliverySet(paymentId: string, deliverySetId: string): Promise<string> {
    const oxid = cryptoRandom();
    await this.execute(
      `INSERT INTO oxobject2payment (OXID, OXPAYMENTID, OXOBJECTID, OXTYPE) VALUES (?, ?, ?, 'oxdelset')`,
      [oxid, paymentId, deliverySetId],
    );
    return oxid;
  }

  async removePaymentAssignment(oxid: string): Promise<void> {
    await this.execute(`DELETE FROM oxobject2payment WHERE OXID = ?`, [oxid]);
  }

  // ───────────────────────────────────────────────────────────────────────
  // oxcategories — used by the issue #141 menu specs.
  //
  // We only need the cleanup side (DELETE) here: tests create categories
  // through the admin form (CategoryAdminPage) so the create path
  // exercises the real oxleft/oxright/oxrootid bookkeeping. Cleanup,
  // however, is a chore that should not depend on the admin GUI — the
  // post-test DELETE just removes the row by OXID.
  // ───────────────────────────────────────────────────────────────────────

  async findCategoryByTitle(title: string): Promise<string | null> {
    const rows = await this.query<{ OXID: string }>(
      `SELECT OXID FROM oxcategories WHERE OXTITLE = ? AND OXSHOPID = 1 LIMIT 1`,
      [title],
    );
    return rows[0]?.OXID ?? null;
  }

  async categoryExists(oxid: string): Promise<boolean> {
    const rows = await this.query<{ c: number }>(
      `SELECT COUNT(*) AS c FROM oxcategories WHERE OXID = ?`,
      [oxid],
    );
    return (rows[0]?.c ?? 0) > 0;
  }

  /**
   * Delete a category by OXID. Use `cascade: true` to also remove every
   * descendant (oxleft/oxright nested-set range) — useful for cleaning up
   * a 2-level + 3-level tree the test created.
   *
   * Caveat: we do NOT call OXID's `Category::delete()` (which would also
   * tidy oxobject2category, oxseo, etc.). For test categories that have
   * no products / SEO entries, a plain DELETE is sufficient; if that
   * stops being true, swap this for an admin-fnc=delete invocation.
   */
  async deleteCategory(oxid: string, opts: { cascade?: boolean } = {}): Promise<number> {
    if (opts.cascade) {
      const rows = await this.query<{ OXLEFT: number; OXRIGHT: number; OXROOTID: string }>(
        `SELECT OXLEFT, OXRIGHT, OXROOTID FROM oxcategories WHERE OXID = ? LIMIT 1`,
        [oxid],
      );
      const root = rows[0];
      if (!root) return 0;
      const [result] = await this.pool.query<import('mysql2').ResultSetHeader>(
        `DELETE FROM oxcategories
         WHERE OXROOTID = ? AND OXLEFT >= ? AND OXRIGHT <= ?`,
        [root.OXROOTID, root.OXLEFT, root.OXRIGHT],
      );
      return result.affectedRows ?? 0;
    }
    const [result] = await this.pool.query<import('mysql2').ResultSetHeader>(
      `DELETE FROM oxcategories WHERE OXID = ?`,
      [oxid],
    );
    return result.affectedRows ?? 0;
  }

  /**
   * Delete a category by title. Returns the number of rows removed
   * (0 if the title was not present — cleanup helpers shouldn't throw).
   */
  async deleteCategoryByTitle(title: string, opts: { cascade?: boolean } = {}): Promise<number> {
    const oxid = await this.findCategoryByTitle(title);
    if (!oxid) return 0;
    return this.deleteCategory(oxid, opts);
  }

  // ───────────────────────────────────────────────────────────────────────
  // oxuser / oxorder — used by the checkout, account and order-history
  // specs. Customers are created through the storefront (guest checkout or
  // registration) so the real code path is exercised; this side only reads
  // back and cleans up.
  // ───────────────────────────────────────────────────────────────────────

  async findUserIdByEmail(email: string): Promise<string | null> {
    const rows = await this.query<{ OXID: string }>(
      `SELECT OXID FROM oxuser WHERE OXUSERNAME = ? AND OXSHOPID = 1 LIMIT 1`,
      [email],
    );
    return rows[0]?.OXID ?? null;
  }

  /**
   * Store a saved shipping address for a customer, for specs that need a choice
   * of addresses on the user step. `deleteCustomerByEmail` removes it again.
   */
  async seedShippingAddress(
    userId: string,
    input: { firstName: string; lastName: string; street: string; streetNo: string; zip: string; city: string },
  ): Promise<string> {
    const oxid = cryptoRandom();
    await this.execute(
      `INSERT INTO oxaddress
         (OXID, OXADDRESSUSERID, OXUSERID, OXFNAME, OXLNAME, OXSTREET, OXSTREETNR, OXZIP, OXCITY, OXCOUNTRYID, OXCOUNTRY)
       VALUES (?, '', ?, ?, ?, ?, ?, ?, ?, 'a7c40f631fc920687.20179984', 'Deutschland')`,
      [oxid, userId, input.firstName, input.lastName, input.street, input.streetNo, input.zip, input.city],
    );
    return oxid;
  }

  async findOrdersByUserEmail(
    email: string,
  ): Promise<{ oxid: string; orderNr: number; totalSum: number; paymentType: string; email: string }[]> {
    const rows = await this.query<{
      OXID: string;
      OXORDERNR: number;
      OXTOTALORDERSUM: string;
      OXPAYMENTTYPE: string;
      OXBILLEMAIL: string;
    }>(
      `SELECT o.OXID, o.OXORDERNR, o.OXTOTALORDERSUM, o.OXPAYMENTTYPE, o.OXBILLEMAIL
         FROM oxorder o JOIN oxuser u ON u.OXID = o.OXUSERID
        WHERE u.OXUSERNAME = ? ORDER BY o.OXORDERNR`,
      [email],
    );
    return rows.map((r) => ({
      oxid: r.OXID,
      orderNr: r.OXORDERNR,
      totalSum: Number(r.OXTOTALORDERSUM),
      paymentType: r.OXPAYMENTTYPE,
      email: r.OXBILLEMAIL,
    }));
  }

  /**
   * Remove a customer (registered or guest) with everything a checkout or
   * registration leaves behind: orders + order articles, addresses, saved
   * payments, baskets, group links, newsletter and remark rows. Stock and
   * sold amount of the ordered products are restored so repeated runs do not
   * drain the demo stock. Idempotent — unknown emails are ignored.
   */
  async deleteCustomerByEmail(email: string): Promise<void> {
    const userId = await this.findUserIdByEmail(email);
    if (!userId) return;

    const lines = await this.query<{ OXARTID: string; OXAMOUNT: number }>(
      `SELECT oa.OXARTID, oa.OXAMOUNT FROM oxorderarticles oa
         JOIN oxorder o ON o.OXID = oa.OXORDERID WHERE o.OXUSERID = ?`,
      [userId],
    );
    for (const line of lines) {
      await this.execute(
        `UPDATE oxarticles SET OXSTOCK = OXSTOCK + ?, OXSOLDAMOUNT = GREATEST(OXSOLDAMOUNT - ?, 0) WHERE OXID = ?`,
        [line.OXAMOUNT, line.OXAMOUNT, line.OXARTID],
      );
    }

    const orderIds = `SELECT OXID FROM oxorder WHERE OXUSERID = ?`;
    await this.execute(`DELETE FROM oxorderfiles WHERE OXORDERID IN (${orderIds})`, [userId]);
    await this.execute(`DELETE FROM oxorderarticles WHERE OXORDERID IN (${orderIds})`, [userId]);
    await this.execute(`DELETE FROM oxorder WHERE OXUSERID = ?`, [userId]);
    await this.execute(
      `DELETE FROM oxuserbasketitems WHERE OXBASKETID IN (SELECT OXID FROM oxuserbaskets WHERE OXUSERID = ?)`,
      [userId],
    );
    await this.execute(`DELETE FROM oxuserbaskets WHERE OXUSERID = ?`, [userId]);
    await this.execute(`DELETE FROM oxaddress WHERE OXUSERID = ?`, [userId]);
    await this.execute(`DELETE FROM oxuserpayments WHERE OXUSERID = ?`, [userId]);
    await this.execute(`DELETE FROM oxnewssubscribed WHERE OXUSERID = ?`, [userId]);
    await this.execute(`DELETE FROM oxremark WHERE OXPARENTID = ?`, [userId]);
    await this.execute(`DELETE FROM oxobject2group WHERE OXOBJECTID = ?`, [userId]);
    await this.execute(`DELETE FROM oxuser WHERE OXID = ?`, [userId]);
  }
}

function cryptoRandom(): string {
  return [...crypto.getRandomValues(new Uint8Array(16))]
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
}
