import { expect, type Page } from '@playwright/test';
import { Base } from './base';
import { Selectors } from './selectors';
import { Urls } from '../utils/testData';

const S = Selectors.adminScreens;

/**
 * Page Object for the screens new-UI admin app parts that have no older page object:
 * Modules quick setup, Email marketing lists, the old integration links, the
 * "Used on" dialog, state cards, Help quick actions and the User Directories
 * list. Actions are do* methods, assertions validate* methods.
 */
export class AdminScreensPage extends Base {
    constructor(page: Page) {
        super(page);
    }

    /** The admin app URL of a hash route (`/modules`). */
    appUrl(route: string): string {
        return `${Urls.baseUrl}/wp-admin/admin.php?page=wp-user-frontend#${route}`;
    }

    /**
     * Open an app route with a fresh page load: a hash-only change keeps the
     * route table (and module state) of the page that is already open.
     */
    async openRoute(route: string): Promise<void> {
        await this.page.goto(`${Urls.baseUrl}/wp-admin/index.php`);
        await this.page.goto(this.appUrl(route));
        await this.page.waitForLoadState('networkidle');
    }

    /** Open a classic admin page slug (`wpuf_mailchimp`). */
    async openAdminPage(slug: string): Promise<void> {
        await this.page.goto(`${Urls.baseUrl}/wp-admin/admin.php?page=${slug}`);
        await this.page.waitForLoadState('networkidle');
    }

    /** The current app route (hash without `#`). */
    route(): string {
        return new URL(this.page.url()).hash.replace(/^#/, '');
    }

    /** Turn a Pro module on or off through the Modules screen's REST route. */
    async doSetModule(id: string, active: boolean): Promise<void> {
        const ok = await this.page.evaluate(async ([module, on]) => {
            const wp = (window as unknown as { wp: { apiFetch: (o: object) => Promise<unknown> } }).wp;
            return !!(await wp.apiFetch({ path: '/wpuf/v1/admin/modules', method: 'POST', data: { module, active: on } }));
        }, [id, active] as const);
        expect(ok, `module ${id} -> ${active}`).toBeTruthy();
    }

    /** One settings section's stored values (wpuf/v1/settings). */
    async readSettings(section: string): Promise<Record<string, unknown>> {
        return this.page.evaluate(async (id) => {
            const wp = (window as unknown as { wp: { apiFetch: (o: object) => Promise<{ data: { values: Record<string, Record<string, unknown>> } }> } }).wp;
            return (await wp.apiFetch({ path: '/wpuf/v1/settings' })).data.values[id] || {};
        }, section);
    }

    /** The settings section ids the server sends (a module that is off has none). */
    async settingsSections(): Promise<string[]> {
        return this.page.evaluate(async () => {
            const wp = (window as unknown as { wp: { apiFetch: (o: object) => Promise<{ data: { sections: { id: string }[] } }> } }).wp;
            return (await wp.apiFetch({ path: '/wpuf/v1/settings' })).data.sections.map((section) => section.id);
        });
    }

    // Modules quick setup.

    async doOpenModuleSettings(id: string): Promise<void> {
        await this.page.locator(S.modules.settingsButton(id)).click();
        await expect(this.page.locator(S.dialog)).toBeVisible();
        await expect(this.page.locator(S.dialogSave)).toBeVisible();
    }

    async doCloseDialog(): Promise<void> {
        await this.page.locator(S.dialogCancel).last().click();
        await expect(this.page.locator(S.dialog)).toHaveCount(0);
    }

    async validateDialogTitle(title: string): Promise<void> {
        await expect(this.page.locator(S.dialogTitle).first()).toHaveText(title);
    }

    async validateDialogMailCardSelected(card: string): Promise<void> {
        await expect(this.page.locator(S.dialogMailCard(card))).toHaveAttribute('aria-selected', 'true');
    }

    async validateDialogInputCount(count: number): Promise<void> {
        await expect(this.page.locator(S.dialogInputs)).toHaveCount(count);
    }

    /** Fill the only text field of the dialog and save. */
    async doSaveDialogValue(value: string): Promise<void> {
        await this.page.locator(S.dialogInputs).first().fill(value);
        await this.page.locator(S.dialogSave).click();
        await expect(this.page.locator(S.savedToast).first()).toBeVisible();
        await expect(this.page.locator(S.dialog)).toHaveCount(0);
    }

    async validateModuleSettingsControl(id: string, kind: 'dialog' | 'link' | 'none', href?: string): Promise<void> {
        const button = this.page.locator(S.modules.settingsButton(id));
        const link = this.page.locator(S.modules.settingsLink(id));

        await expect(this.page.locator(S.modules.card(id))).toBeVisible();
        await expect(button).toHaveCount('dialog' === kind ? 1 : 0);
        await expect(link).toHaveCount('link' === kind ? 1 : 0);

        if ('link' === kind && href) {
            await expect(link).toHaveAttribute('href', href);
        }
    }

    // Email marketing.

    async doOpenMailCard(id: string): Promise<void> {
        await this.page.locator(S.mail.card(id)).click();
        await expect(this.page.locator(S.mail.card(id))).toHaveAttribute('aria-selected', 'true');
    }

    async validateMailListRows(count: number, firstRowText?: string): Promise<void> {
        await expect(this.page.locator(S.mail.listRows)).toHaveCount(count);

        if (firstRowText) {
            await expect(this.page.locator(S.mail.listRows).first()).toContainText(firstRowText);
        }
    }

    async validateNoMailLists(): Promise<void> {
        await expect(this.page.locator(S.mail.lists)).toHaveCount(0);
    }

    async validateMailCards(ids: string[]): Promise<void> {
        await expect(this.page.locator(S.mail.field)).toBeVisible();
        const shown = await this.page.locator(`${S.mail.field} [data-settings-card]`).evaluateAll((cards) => cards.map((card) => (card as HTMLElement).dataset.settingsCard));
        expect(shown.sort()).toEqual([...ids].sort());
    }

    async validateRoute(pattern: RegExp): Promise<void> {
        await expect.poll(() => this.route()).toMatch(pattern);
    }

    // Used on.

    async doOpenUsedOn(formTitle: string): Promise<void> {
        await this.page.locator(S.usedOn.countIn(formTitle)).click();
        await expect(this.page.locator(S.dialog)).toBeVisible();
    }

    async validateUsedOnDialog(rows: number): Promise<void> {
        await expect(this.page.locator(S.dialogRows)).toHaveCount(rows);
        // View and Edit both carry an icon.
        for (const label of ['View', 'Edit']) {
            await expect(this.page.locator(S.dialogLink(label)).first().locator('svg')).toHaveCount(1);
        }
        await expect(this.page.locator(S.dialogAddNewPage)).toBeVisible();
    }

    async validateAddToPage(formTitle: string, shortcodeFragment: string): Promise<void> {
        const link = this.page.locator(S.usedOn.addToPage(formTitle));
        await expect(link).toBeVisible();
        expect(decodeURIComponent((await link.getAttribute('href')) || '')).toContain(shortcodeFragment);
    }

    // State cards.

    async validateStateCard(title: string, action: string): Promise<void> {
        await expect(this.page.locator(S.stateCard.title)).toHaveText(title);
        await expect(this.page.locator(S.stateCard.action(action))).toBeVisible();
        await expect(this.page.locator(S.stateCard.uiSwitch)).toHaveAttribute('href', /wpuf_ui=classic/);
    }

    async doStateCardAction(action: string): Promise<void> {
        await this.page.locator(S.stateCard.action(action)).click();
    }

    // Help.

    async doOpenHelpTopic(id: string): Promise<void> {
        await this.page.locator(S.help.topic(id)).click();
        await expect(this.page.locator(S.help.topic(id))).toHaveAttribute('aria-current', 'page');
    }

    /** Every expected tile is there (a Pro site has a few more, such as Coupons). */
    async validateHelpQuickActions(labels: string[]): Promise<void> {
        for (const label of labels) {
            await expect(this.page.locator(S.help.quickAction(label))).toHaveCount(1);
        }
    }

    async doHelpQuickAction(label: string): Promise<void> {
        await this.page.locator(S.help.quickAction(label)).click();
    }

    // User Directories.

    /** Create a directory through the setup page; returns its id. */
    async doCreateDirectory(title: string): Promise<string> {
        await this.openRoute('/user-directories/new');
        await this.page.locator(S.userDirectories.titleInput).fill(title);
        await this.page.locator(S.userDirectories.createDirectory).click();
        const shortcode = this.page.locator(S.userDirectories.doneShortcode).first();
        await expect(shortcode).toBeVisible();
        const id = ((await shortcode.innerText()).match(/\d+/) || [''])[0];
        expect(id, 'directory id in the shortcode').not.toBe('');
        return id;
    }

    async validateFrontDirectory(minCards: number): Promise<void> {
        await expect(this.page.locator(S.userDirectories.frontRoot)).toBeVisible();
        await expect.poll(() => this.page.locator(S.userDirectories.frontCards).count()).toBeGreaterThanOrEqual(minCards);
    }

    async doSearchFrontDirectory(term: string): Promise<void> {
        await this.page.locator(S.userDirectories.frontSearch).fill(term);
    }

    /** Select every row, run a bulk action, confirm it when asked, wait for the toast. */
    async doBulk(action: string, confirm: string, toast: string): Promise<void> {
        await this.page.getByRole('checkbox', { name: 'Select all' }).click();
        await this.page.getByRole('button', { name: action, exact: true }).click();
        if (confirm) {
            await this.page.locator(`[role="alertdialog"], ${S.dialog}`).last().getByRole('button', { name: confirm }).click();
        }
        await expect(this.page.getByText(toast).first()).toBeVisible();
    }

    async validateNoDirectoryRows(): Promise<void> {
        await expect(this.page.locator(S.userDirectories.rows)).toHaveCount(0);
    }

    async validateDirectoryRow(title: string): Promise<void> {
        await expect(this.page.locator(S.userDirectories.row(title))).toBeVisible();
        await expect(this.page.locator(S.userDirectories.row(title))).toContainText('[wpuf_user_listing id=');
    }
}
