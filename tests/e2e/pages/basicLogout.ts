import * as dotenv from 'dotenv';
dotenv.config({ quiet: true });
import { expect, Page } from '@playwright/test';
import { Selectors } from './selectors';
import { Urls } from '../utils/testData';
import { Base } from './base';

export class BasicLogoutPage extends Base {

    constructor(page: Page) {
        super(page);
    }

    async logOut() {
        await this.navigateToURL(this.wpAdminPage );

        // "Log Out" lives in the admin bar's hover menu, which can close again before
        // the click (a late layout shift moves the pointer off it): hover and click
        // as one step, retried.
        // A member without admin access is sent from wp-admin to the frontend, where there
        // is no admin bar menu: use WordPress' own logout screen then.
        if (!(await this.page.locator(Selectors.logout.basicLogout.logoutHoverUsername).first().isVisible().catch(() => false))) {
            await this.navigateToURL(`${Urls.baseUrl}/wp-login.php?action=logout`);
            await this.page.locator('a[href*="action=logout"]').first().click();
        } else {
            await expect(async () => {
                // A click whose logout redirect outlasts the 3 s click timeout still logged
                // out: the next try must not look for an admin bar that is gone.
                if (/[?&]loggedout=true/.test(this.page.url())) {
                    return;
                }
                await this.page.hover(Selectors.logout.basicLogout.logoutHoverUsername);
                const link = this.page.locator(Selectors.logout.basicLogout.logoutButton).first();
                const href = await link.getAttribute('href');
                // A menu click whose navigation never starts (seen under load on the shared
                // headed browser; the server answers a logout in under a second): open the
                // same nonce'd Log Out URL the click would.
                await link.click({ timeout: 3000 }).catch(async (error) => {
                    if (!href) {
                        throw error;
                    }
                    await this.page.goto(href);
                });
            }).toPass({ timeout: 30000 });

            // A Log Out nonce from an older session gets WordPress' "Do you really want to
            // log out?" screen: confirm there with its fresh link, as the member path does.
            if (/[?&]action=logout/.test(this.page.url()) && !/[?&]loggedout=true/.test(this.page.url())) {
                await this.page.locator('a[href*="action=logout"]').first().click();
            }
        }

        //Validate LOGOUT
        await this.assertionValidate(Selectors.logout.basicLogout.logoutSuccess);
        console.log('LogOut Done');


    }

    async logoutFE() {
        await this.navigateToURL(this.wpAdminPage );

        await this.validateAndClick(Selectors.logout.basicLogout.logoutButtonFE);
        await this.validateAndClick(Selectors.logout.basicLogout.confirmLogoutFE);

        //Validate LOGOUT
        await this.assertionValidate(Selectors.logout.basicLogout.logoutSuccess);
        console.log('LogOut Done');
    }

    async signOutFE(){
        await this.navigateToURL(this.accountPage);

        await this.validateAndClick(Selectors.logout.basicLogout.signOutButton);
    }
}
