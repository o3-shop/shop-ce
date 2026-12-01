import { test, expect } from '../../../fixtures';
import { AdminModulePage } from '../../../pages/admin/module/ModulePage';
import { ensureModuleInstalled } from '../../../helpers/config';

// The tinymce-editor satellite: cloned into source/modules/o3-shop/ by the
// docker entrypoint and by the CI e2e job.
const MODULE_ID = 'o3-tinymce-editor';
const MODULE_PATH = 'source/modules/o3-shop/tinymce-editor';
const MODULE_TITLE = 'TinyMCE Editor';

test.describe('admin Extensions -> Modules', () => {
  test.beforeAll(async () => {
    await ensureModuleInstalled(MODULE_ID, MODULE_PATH);
  });

  test('P0 a module can be deactivated and re-activated; its settings tab opens', async ({
    adminPage,
  }) => {
    const module = new AdminModulePage(adminPage, MODULE_ID);
    await module.goto();
    await expect(module.title).toHaveText(MODULE_TITLE);
    const wasActive = await module.isActive();

    try {
      // Start from the inactive state, whatever the shop had before.
      if (wasActive) {
        await module.deactivate();
      }
      await expect(module.activateButton).toBeVisible();
      await expect(module.deactivateButton).toHaveCount(0);

      await module.activate();
      await expect(module.deactivateButton).toBeVisible();
      await expect(module.activateButton).toHaveCount(0);

      // Settings tab of the active module renders its settings form.
      await module.gotoSettings();
      await expect(module.settingsForm).toBeVisible();
      await expect(module.settingField('aTinyMCE_classes')).toHaveCount(1);

      // And the module can be switched off again.
      await module.goto();
      await module.deactivate();
      await expect(module.activateButton).toBeVisible();
    } finally {
      // Leave the shop as we found it.
      await module.goto();
      if ((await module.isActive()) !== wasActive) {
        await (wasActive ? module.activate() : module.deactivate());
      }
    }
  });
});
