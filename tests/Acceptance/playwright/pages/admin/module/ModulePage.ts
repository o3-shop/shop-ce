import { Page, Locator } from '@playwright/test';
import { BaseAdminPage } from '../BaseAdminPage';

/**
 * POM for Extensions -> Modules: the module detail screen (cl=module_main)
 * with its activate / deactivate button, and the module settings tab
 * (cl=module_config).
 *
 * Like the other admin screens, navigating the top-level page straight to
 * the controller URL renders the form markup directly (the frameset only
 * wraps the admin "home" view), so selectors are top-level.
 */
export class AdminModulePage extends BaseAdminPage {
  constructor(page: Page, private readonly moduleId: string) {
    super(page);
  }

  async goto(): Promise<void> {
    await this.open('module_main');
  }

  async gotoSettings(): Promise<void> {
    await this.open('module_config');
  }

  /** The stoken can only be read from the framed admin home, so remember it for later navigations. */
  private stoken?: string;

  private async open(controller: 'module_main' | 'module_config'): Promise<void> {
    this.stoken ??= await this.extractStoken();
    await this.page.goto(
      `/admin/index.php?cl=${controller}&oxid=${this.moduleId}&stoken=${this.stoken}`,
      { waitUntil: 'domcontentloaded' },
    );
  }

  get title(): Locator {
    return this.page.locator('h1').first();
  }

  get activateButton(): Locator {
    return this.page.locator('#module_activate');
  }

  get deactivateButton(): Locator {
    return this.page.locator('#module_deactivate');
  }

  async isActive(): Promise<boolean> {
    return (await this.deactivateButton.count()) > 0;
  }

  async activate(): Promise<void> {
    await this.activateButton.click();
  }

  async deactivate(): Promise<void> {
    await this.deactivateButton.click();
  }

  /** The settings form of the module (cl=module_config). */
  get settingsForm(): Locator {
    return this.page.locator('#moduleConfiguration');
  }

  /** A module setting by its metadata name (any of the `conf*[name]` input types). */
  settingField(name: string): Locator {
    return this.settingsForm.locator(`[name$="[${name}]"]`);
  }
}
