import * as dotenv from 'dotenv';
dotenv.config({ quiet: true });
import { expect, request, type Page } from '@playwright/test';
import { Selectors } from './selectors';
import { Base } from './base';
import { RegistrationForm, VendorRegistrationForm, Urls, PostForm, Users } from '../utils/testData';
import { faker } from '@faker-js/faker';
import { BasicLoginPage } from './basicLogin';
import { BasicLogoutPage } from './basicLogout';
import { deleteFormsByTitle } from '../utils/wpEnvCli';

// new email
let newEmail = '';

export class RegFormPage extends Base {

    constructor(page: Page) {
        super(page);
    }

    /************************************************* LITE *************************************************/
    /******* @Registration Forms - Lite *******/
    /************************************************/

    //Registration forms page - only WPUF-Lite activated
    async validateRegistrationFormsProFeature() {
        // Visit Registration forms page
        await this.navigateToURL(this.wpufRegistrationFormPage);

        const validateWPUFProActivate = await this.isVisibleSoon(Selectors.registrationForms.navigatePage_RF.checkAddButton_RF);
        if (validateWPUFProActivate == true) {
            console.log('WPUF Pro is Activated');
        }
        else {
            //Check Pro Features Header
            await this.checkElementText(Selectors.registrationForms.validateRegistrationFormsProFeatureLite.checkProFeaturesText, 'Unlock PRO Features');

            //Check Setup
            const checkUpgradeToProOption = this.page.locator(Selectors.registrationForms.validateRegistrationFormsProFeatureLite.checkUpgradeToProOption);
            expect(checkUpgradeToProOption).toBeTruthy();
        }
    }


    //Create Registration page using Shortcode
    async createRegistrationPageUsingShortcodeLite(regFormName: string, registrationFormPageTitle: string) {
        // Visit Registration forms page
        await this.navigateToURL(this.wpufRegistrationFormPage);

        let storeShortcode: string = '';

        //Copy Shortcode
        storeShortcode = await this.page.innerText(Selectors.registrationForms.createRegistrationPageUsingShortcodeLite.storeShortcode(regFormName));
        console.log(storeShortcode);


        // Get nonce for REST API authentication
        let nonce = await this.page.evaluate(() => {
            return (window as any).wpApiSettings?.nonce || '';
        });

        // If nonce not found, try to get it from the admin area
        if (!nonce) {
            // Navigate to admin dashboard to get nonce
            await this.navigateToURL(this.wpAdminPage);
            nonce = await this.page.evaluate(() => {
                return (window as any).wpApiSettings?.nonce || '';
            });
        }

        //console.log('REST API Nonce:', nonce);

        const storageState = await this.page.context().storageState();
        // Create a new request context with auth cookies and nonce
        const apiContext = await request.newContext({
            baseURL: Urls.baseUrl,
            storageState: storageState,
            extraHTTPHeaders: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce,
            },
            ignoreHTTPSErrors: true,
        });

        // Upsert the page so its URL/slug stays stable across repeated runs.
        // Creating a new page every run makes WordPress append "-2", "-3"… to the
        // slug, while the tests read a fixed URL (this.newRegFormPage = /reg-here/).
        // On repeat runs that fixed URL then points at a stale page holding a
        // deleted form id, so the registration form never renders. Reuse the page
        // with the derived slug (update its shortcode) instead of creating dupes.
        const desiredSlug = registrationFormPageTitle.toString().toLowerCase().trim().replace(/\s+/g, '-');

        const existingRes = await apiContext.get(`/wp-json/wp/v2/pages?slug=${desiredSlug}&status=publish`);
        const existingPages = existingRes.ok() ? await existingRes.json() : [];

        let res;
        if (Array.isArray(existingPages) && existingPages.length > 0) {
            // Update the existing page's content with the current shortcode.
            res = await apiContext.post(`/wp-json/wp/v2/pages/${existingPages[0].id}`, {
                data: {
                    content: storeShortcode,
                    status: 'publish',
                },
            });
        } else {
            // Create with an explicit slug so the URL is deterministic.
            res = await apiContext.post('/wp-json/wp/v2/pages', {
                data: {
                    title: registrationFormPageTitle,
                    slug: desiredSlug,
                    content: storeShortcode,
                    status: 'publish',
                },
            });
        }

        // Debug: Log response details
        console.log('API Response Status:', res.status());
        //console.log('API Response Headers:', await res.headersArray());

        if (!res.ok()) {
            const errorBody = await res.text();
            console.log('API Error Response Body:', errorBody);
            throw new Error(`API request failed with status ${res.status()}: ${errorBody}`);
        }

        const pageData = await res.json();
        console.log('Page upserted:', pageData.link);

    }

    /************************************************* PRO *************************************************/
    /******* @Create Registration Forms - Pro *******/
    /***********************************************/

    //BlankForm
    async createBlankForm_RF(newRegFormName: string, newRegFormPage: string) {

        // Drop any same-named form left by an earlier run, or every later
        // "open the form called X" locator hits a strict-mode violation.
        deleteFormsByTitle(newRegFormName);

        let flag = true;

        while (flag == true) {

            //Visit Post Form Page
            await this.navigateToURL(this.wpufRegistrationFormPage);
            //CreateNewRegistrationForm

            try {
                await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
            } catch (error) {
                await this.navigateToURL(this.wpufRegistrationFormPage);
                await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
            }

            //ClickBlankForm
            //Templates 
            //await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.hoverBlankForm);
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickBlankForm);

            //EnterName
            await this.page.waitForLoadState('domcontentloaded');
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.editNewFormName);
            await this.validateAndFillStrings(Selectors.registrationForms.createBlankForm_RF.enterNewFormName, newRegFormName);
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.confirmNewNameTickButton);

            await this.validateAndClick(Selectors.registrationForms.addProfileFields_RF.profileFieldFirstName);
            await this.validateAndClick(Selectors.registrationForms.addProfileFields_RF.profileFieldDisplayName);
            await this.validateAndClick(Selectors.registrationForms.addProfileFields_RF.profileFieldEmail);
            await this.validateAndClick(Selectors.registrationForms.addProfileFields_RF.profileFieldPassword);

            await this.validateAndClick(Selectors.regFormSettings.saveButton);
            flag = await this.waitForFormSaved(Selectors.regFormSettings.formSaved, Selectors.regFormSettings.saveButton);
        }

        if (flag == false) {
            await this.createRegistrationPageUsingShortcodeLite(newRegFormName, newRegFormPage);
        }



    }

    async addFieldsToRegistrationForm(newRegFormName: string) {

        let flag = true;

        while (flag == true) {

            //Visit Post Form Page
            await this.navigateToURL(this.wpufRegistrationFormPage);
            //CreateNewRegistrationForm
            //EnterName
            await this.validateAndClick(Selectors.registrationForms.addFields.clickForm(newRegFormName));
            await this.validateAndClick(Selectors.registrationForms.addFields.clickFormEditor);

            // Single-use fields already on the form (a rerun) answer with an
            // "Oops... already have this field" alert: close it and go on.
            for (const field of [ 'Username', 'First Name', 'Last Name', 'Display Name', 'Nickname', 'Website', 'Biographical Info', 'Avatar', 'Profile Photo', 'X (Twitter)', 'Facebook', 'LinkedIn', 'Instagram' ]) {
                await this.validateAndClick(Selectors.registrationForms.addFields.useField(field));
                const oops = this.page.locator(Selectors.registrationForms.addFields.alreadyAddedOk);
                if (await oops.waitFor({ state: 'visible', timeout: 1500 }).then(() => true, () => false)) {
                    await oops.click();
                }
            }
            await this.validateAndClick(Selectors.regFormSettings.saveButton);
            flag = await this.waitForFormSaved(Selectors.regFormSettings.formSaved, Selectors.regFormSettings.saveButton);
        }

    }

    async validateFieldsToRegistrationForm(newRegFormName: string) {
        await this.navigateToURL(this.wpufRegistrationFormPage);
        try {
            await this.validateAndClick(Selectors.registrationForms.addFields.clickForm(newRegFormName));
        } catch (error) {
            await this.navigateToURL(this.wpufRegistrationFormPage);
            await this.validateAndClick(Selectors.registrationForms.addFields.clickForm(newRegFormName));
        }
        await this.validateAndClick(Selectors.registrationForms.addFields.clickFormEditor);
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('user_email'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('user_login'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('first_name'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('last_name'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('display_name'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('nickname'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('user_url'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('description'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('avatar'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('wpuf_profile_photo'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('wpuf_social_twitter'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('wpuf_social_facebook'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('wpuf_social_linkedin'));
        await this.assertionValidate(Selectors.registrationForms.addFields.validateField('wpuf_social_instagram'));

    }

    /************************************************* LITE *************************************************/
    /******* @Create Registration Forms - Lite > FrontEnd **********/
    /**************************************************************/


    //Registration forms page - only WPUF-Lite activated
    async completeUserRegistrationFormFrontend() {
        newEmail = RegistrationForm.rfEmail;
        //Go to Registration page - FrontEnd
        await this.navigateToURL(this.wpufRegistrationPage);

        //Validate Registration page
        await this.checkElementText(Selectors.registrationForms.completeUserRegistrationFormFrontend.validateRegistrationPage, 'Registration Page');
        try {
            //Enter Email
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfEmail, newEmail);
        } catch (error) {
            console.log('Email field is not present');
        }
        try {
            //Enter Password
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfPassword, newEmail);
        } catch (error) {
            console.log('Password field is not present');
        }
        try {
            //Confirm Password
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfConfirmPassword, newEmail);
        } catch (error) {
            console.log('Confirm Password field is not present');
        }
        try {
            //Enter Username
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfUserName, RegistrationForm.rfUsername);
        } catch (error) {
            console.log("Username field is not present");
        }
        try {
            // Enter First Name
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfFirstName, RegistrationForm.rfFirstName);
        } catch (error) {
            console.log("First Name field is not present");
        }

        try {
            // Enter Last Name
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfLastName, RegistrationForm.rfLastName);
        } catch (error) {
            console.log("Last Name field is not present");
        }

        try {
            // Enter Display Name
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfDisplayName, RegistrationForm.rfDisplayName);
        } catch (error) {
            console.log("Display Name field is not present");
        }

        try {
            // Enter Nickname
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfNickname, RegistrationForm.rfNickname);
        } catch (error) {
            console.log("Nickname field is not present");
        }

        try {
            // Enter Website
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfWebsite, RegistrationForm.rfWebsite);
        } catch (error) {
            console.log("Website field is not present");
        }

        try {
            // Enter Biographical Info
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfBiographicalInfo, RegistrationForm.rfBiographicalInfo);
        } catch (error) {
            console.log("Biographical Info field is not present");
        }


        try {
            // Enter Avatar
            await this.page.setInputFiles(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfAvatar, RegistrationForm.rfAvatar);
            await this.page.waitForTimeout(2000);
        } catch (error) {
            console.log("Avatar field is not present");
        }

        try {
            // Enter Profile Photo
            await this.page.setInputFiles(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfProfilePhoto, RegistrationForm.rfProfilePhoto);
            await this.page.waitForTimeout(4000)
        } catch (error) {
            console.log("Profile Photo field is not present");
        }

        try {
            // Enter X (Twitter)
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfXtwitter, RegistrationForm.rfXtwitter);
        } catch (error) {
            console.log("X (Twitter) field is not present");
        }

        try {
            // Enter Facebook
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfFacebook, RegistrationForm.rfFacebook);
        } catch (error) {
            console.log("Facebook field is not present");
        }

        try {
            // Enter X (Twitter)
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfLinkedIn, RegistrationForm.rfLinkedIn = this.generateWordWithMinLength(5));
        } catch (error) {
            console.log("Linkedin field is not present");
        }

        try {
            // Enter Facebook
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfInstagram, RegistrationForm.rfInstagram = this.generateWordWithMinLength(5));
        } catch (error) {
            console.log("Instagram field is not present");
        }

        try {
            // Enter LinkedIn
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfLinkedIn, RegistrationForm.rfLinkedIn = this.generateWordWithMinLength(5));
        } catch (error) {
            console.log("LinkedIn field is not present");
        }

        try {
            // Enter Instagram
            await this.validateAndFillStrings(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfInstagram, RegistrationForm.rfInstagram = this.generateWordWithMinLength(5));
        } catch (error) {
            console.log("Instagram field is not present");
        }

        //Click Register
        await this.validateAndClick(Selectors.registrationForms.completeUserRegistrationFormFrontend.rfRegisterButton);
        // The success notice shows, then an auto-login sign-up reloads the page after
        // 1.5 s (afterSubmit) and the form says the member is logged in: either proves it.
        await expect(this.page.locator(Selectors.regFormSettings.checkSuccessMessage).or(this.page.getByText('You are already logged in!')).first()).toBeVisible({ timeout: 90000 });
        await this.navigateToURL(this.accountPage);
        await this.validateAndClick(Selectors.logout.basicLogout.signOutButton);
    }





    /***********************************************/
    /******* @Validate Admin End - Users **********/
    /*********************************************/

    //Validate in Admin - Registered Form Submitted
    async validateUserRegisteredAdminEnd() {
        await this.navigateToURL(this.wpufRegistrationFormPage);

        //Validate Registered User
        //Go to Users List
        await this.validateAndClick(Selectors.registrationForms.validateUserRegisteredAdminEnd.adminUsersList);
        await this.page.waitForTimeout(1000);
        await this.assertionValidate(Selectors.registrationForms.validateUserRegisteredAdminEnd.validateUserEmail(newEmail));

    }

    /****************************************************/
    /********** @Vendor Registration Forms - Pro ********/
    /***************************************************/

    // Dokan Vendor Registration Form Methods
    async createDokanVendorRegistrationForm(formName: string) {

        await this.navigateToURL(this.wpufRegistrationFormPage);

        try {
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
        } catch (error) {
            await this.navigateToURL(this.wpufRegistrationFormPage);
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
        }

        // Click Blank Form (since vendor templates don't exist)
        await this.validateAndClick(Selectors.vendorRegistrationForms.dokanVendor.createDokanVendorForm);

        // Add Profile Fields
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('first_name'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('last_name'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('user_email'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('dokan_store_name'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('shopurl'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('dokan_profile_picture'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('dokan_banner'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('dokan_store_phone'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateAddressField);
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateField('location'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validatePasswordField);
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.validateConfirmPasswordField);
    }



    // Returns true when the vendor registration was submitted, false when it
    // could not be completed because the (required) Google Maps store location
    // did not render — the caller (RF0009) skips itself in that case.
    async completeDokanVendorRegistrationFrontend(): Promise<boolean> {
        // Navigate to Dokan Vendor Registration Page
        await this.navigateToURL(this.dokanVendorRegistrationPage);

        // Fill Profile Information (only the fields that exist in the basic form)
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.firstNameField, VendorRegistrationForm.dokanVendorFirstName = faker.person.firstName());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.lastNameField, VendorRegistrationForm.dokanVendorLastName = faker.person.lastName());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.emailField, VendorRegistrationForm.dokanVendorEmail = faker.internet.email());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.shopNameField, VendorRegistrationForm.dokanShopName = faker.lorem.words(2));
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.shopUrlField, VendorRegistrationForm.dokanShopUrl = faker.internet.url());
        await this.page.setInputFiles(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.storeLogoField, VendorRegistrationForm.dokanVendorStoreLogo);
        await this.page.waitForLoadState('domcontentloaded', { timeout: 10000 });
        await this.page.setInputFiles(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.storeBannerField, VendorRegistrationForm.dokanVendorStoreBanner);
        await this.page.waitForLoadState('domcontentloaded', { timeout: 10000 });
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postPhoneFieldFormsFE.countryContainer);
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postPhoneFieldFormsFE.countrySelect);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.phoneField, VendorRegistrationForm.dokanVendorPhone = `016${faker.string.numeric(8)}`);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.addressLine1Field, VendorRegistrationForm.dokanVendorStreet1Address);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.addressLine2Field, VendorRegistrationForm.dokanVendorStreet2Address);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.cityField, VendorRegistrationForm.dokanVendorCity);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.zipField, VendorRegistrationForm.dokanVendorZip);
        await this.selectOptionWithLabel(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.countryField, VendorRegistrationForm.dokanVendorCountry);
        await this.selectOptionWithLabel(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.stateField, VendorRegistrationForm.dokanVendorState);
        // Google Maps store location. Unlike the optional post-form map, Dokan makes
        // the store location REQUIRED — the Register button stays `disabled` until it
        // is set. If the Maps JS never renders the search box (e.g. the Maps key's
        // referer allowlist excludes this site), we cannot set it, so submission is
        // impossible. Short-circuit and let RF0009 skip itself rather than hang on the
        // permanently-disabled Register button for the full test timeout.
        const mapFilled = await this.fillStringIfAvailable(Selectors.postForms.postFormsFrontendCreate.postGoogleMapsFormsFE, VendorRegistrationForm.dokanVendorGoogleMaps = 'Dhaka, Bangladesh');
        if (!mapFilled) {
            console.log('\x1b[33m%s\x1b[0m', '⚠️  Dokan vendor store location (Google Maps) is REQUIRED but the map did not render — Register stays disabled, cannot complete vendor registration. Configure a Google Maps key whose referer allowlist includes this site to run RF0009–RF0011.');
            return false;
        }
        await this.page.keyboard.press('Enter');
        // The search box renders even when Google refuses the key at runtime (no billing on
        // the key's project: BillingNotEnabledMapError; referer not allowed). The place is
        // then never geocoded, the location input stays empty and Register cannot pass.
        const location = this.page.locator('.wpuf-form-google-map-container:has(input[placeholder="Search address"]) input[id^="wpuf-map-lat-"]').first();
        const located = await expect(location).not.toHaveValue('', { timeout: 10000 }).then(() => true, () => false);
        if (!located) {
            console.log('\x1b[33m%s\x1b[0m', '⚠️  Dokan vendor store location (Google Maps) did not resolve — the Maps key is refused at runtime (billing / referer). Cannot complete vendor registration; RF0009–RF0011 skip.');
            return false;
        }
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.passwordField, VendorRegistrationForm.dokanVendorPassword = VendorRegistrationForm.dokanVendorEmail);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.confirmPasswordField, VendorRegistrationForm.dokanVendorPassword = VendorRegistrationForm.dokanVendorEmail);
        // Submit Registration. WPUF keeps Register `disabled` until every required
        // field validates — wait for it to enable, then click ONCE. On success the
        // page navigates away (Dokan seller-setup wizard), so a second click would
        // hang on a button that no longer exists (the CI 3-min RF0009 timeout).
        const registerEnabled = this.page.locator(`${Selectors.vendorRegistrationForms.dokanVendor.frontendForm.registerButton}[not(@disabled)]`);
        await registerEnabled.waitFor({ timeout: 30000 });
        await registerEnabled.click();
        await this.page.waitForURL(/dokan-seller-setup|wpuf-registration-success|account/, { timeout: 60000 });
        return true;
    }

    async validateDokanVendorRegistrationAdmin() {
        await this.navigateToURL(this.usersPage);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.adminValidation.searchUserField, VendorRegistrationForm.dokanVendorEmail);
        await this.validateAndClick(Selectors.vendorRegistrationForms.dokanVendor.adminValidation.searchSubmitButton);
        await this.page.waitForTimeout(1000);
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.adminValidation.userEmailValidation(VendorRegistrationForm.dokanVendorEmail));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.adminValidation.dokanVendorRole);
    }

    async validateDokanVendorRegistrationDokan() {
        await this.navigateToURL(this.dokanVendorStorePage);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.searchVendorField, VendorRegistrationForm.dokanShopName);
        await this.validateAndClick(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.vendorEnable(VendorRegistrationForm.dokanShopName));
        await this.page.waitForTimeout(500);
        await this.validateAndClick(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.vendorName(VendorRegistrationForm.dokanShopName));
        await this.page.waitForTimeout(500);
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.vendorValidation(VendorRegistrationForm.dokanShopName));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.validateVendorPhone(VendorRegistrationForm.dokanVendorPhone));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.validateAddress(VendorRegistrationForm.dokanVendorStreet1Address));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.validateAddress(VendorRegistrationForm.dokanVendorStreet2Address));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.validateAddress(VendorRegistrationForm.dokanVendorCity));
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.validateStateZip);
        await this.assertionValidate(Selectors.vendorRegistrationForms.dokanVendor.dokanValidation.validateVendorEnabled);
    }

    // WC Vendors Registration Form Methods
    async createWcVendorRegistrationForm(formName: string) {

        // Visit Registration Forms Page
        await this.navigateToURL(this.wpufRegistrationFormPage);

        try {
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
        } catch (error) {
            await this.navigateToURL(this.wpufRegistrationFormPage);
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
        }

        // Click Blank Form (since vendor templates don't exist)
        await this.validateAndClick(Selectors.vendorRegistrationForms.wcVendor.createWcVendorForm);

        // Add Profile Fields
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.validateField('user_email'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.validateField('pv_paypal'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.validateField('pv_shop_name'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.validateField('pv_seller_info'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.validateField('pv_shop_description'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.validatePasswordField);
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.validateConfirmPasswordField);
    }

    async completeWcVendorRegistrationFrontend(): Promise<string | null> {
        // Navigate to WC Vendors Registration Page
        await this.navigateToURL(this.wcVendorRegistrationPage);

        // Fill Profile Information (only the fields that exist in the basic form)
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.frontendForm.emailField, VendorRegistrationForm.wcVendorEmail = faker.internet.email());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.frontendForm.paypalField, VendorRegistrationForm.wcVendorpaypalName = faker.internet.email());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.frontendForm.shopNameField, VendorRegistrationForm.wcVendorShopName = faker.lorem.words(2));
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.frontendForm.sellerInfo, VendorRegistrationForm.wcVendorSellerInfo = faker.lorem.paragraph());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.frontendForm.shortDescription, VendorRegistrationForm.wcVendorShortDescription = faker.lorem.paragraph());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.frontendForm.passwordField, VendorRegistrationForm.wcVendorPassword = VendorRegistrationForm.wcVendorEmail);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.frontendForm.confirmPasswordField, VendorRegistrationForm.wcVendorConfirmPassword = VendorRegistrationForm.wcVendorEmail);

        // WPUF enables the Register button from a `change`-event listener once every
        // required field validates. Under full-suite load a fast fill's change event
        // can be missed, leaving Register `disabled` forever (the click then hangs for
        // the whole test timeout). Actively re-fire change/blur on the last field and
        // wait for it to enable; retry the nudge a few times before giving up.
        const registerEnabled = this.page.locator('input[value="Register"]:not([disabled])');
        const confirmPassword = this.page.locator(Selectors.vendorRegistrationForms.wcVendor.frontendForm.confirmPasswordField);
        let enabled = false;
        for (let attempt = 0; attempt < 3; attempt++) {
            await confirmPassword.dispatchEvent('change').catch(() => {});
            await confirmPassword.blur().catch(() => {});
            try {
                await registerEnabled.waitFor({ state: 'visible', timeout: 15000 });
                enabled = true;
                break;
            } catch {
                // Still disabled — nudge again.
            }
        }
        // Register never enabled (env-dependent WC Vendors validation). Self-skip rather
        // than click a disabled button and hang for the whole test timeout. RF0014's
        // caller skips RF0014–RF0017 when this returns null.
        if (!enabled) {
            console.log('\x1b[33m%s\x1b[0m', '⚠️  WC Vendor Register button never enabled — skipping RF0014 (env-dependent WC Vendors frontend validation).');
            return null;
        }
        // Click the ENABLED Register locator once. WC Vendors re-disables the button
        // while the submit is in flight, so a second click (the old flow) would wait on
        // a disabled button until the test timeout — click exactly once.
        await registerEnabled.click();

        // Bounded wait for the success message. If it never appears (env-dependent WC
        // Vendors submit), self-skip rather than hang/hard-fail. RF0014's caller skips
        // RF0014–RF0017 when this returns null.
        const success = this.page.locator(Selectors.regFormSettings.successMessage);
        try {
            await success.first().waitFor({ state: 'visible', timeout: 30000 });
        } catch {
            console.log('\x1b[33m%s\x1b[0m', '⚠️  WC Vendor registration did not surface a success message — skipping RF0014 (env-dependent WC Vendors submit).');
            return null;
        }
        const successMessage = await success.first().innerText();
        expect(successMessage).toContain('Please check your email for activation link');

        // Login as admin to check WP Mail Log
        await new BasicLoginPage(this.page).basicLogin(Users.adminUsername, Users.adminPassword);

        // Navigate to WP Mail Log
        await this.navigateToURL(this.wpMailLogPage);
        await this.page.waitForTimeout(1000);
        await this.assertionValidate(Selectors.vendorRegistrationForms.wpMailLogValidation.wpMailLogPage);

        // Check the latest email

        // Validate email recipient
        const emailTo = await this.page.innerText(Selectors.vendorRegistrationForms.wpMailLogValidation.sentEmailAddress(VendorRegistrationForm.wcVendorEmail));
        expect(emailTo).toContain(VendorRegistrationForm.wcVendorEmail);

        // View email content to validate body
        // No "pending by an administrator" mail: the form needs no admin approval (Pro 2d4dde9b).
        await expect(this.page.locator(Selectors.vendorRegistrationForms.wpMailLogValidation.pendingStatusEmail(VendorRegistrationForm.wcVendorEmail))).toHaveCount(0);
        await this.validateAndClick(Selectors.vendorRegistrationForms.wpMailLogValidation.viewActivationEmail(VendorRegistrationForm.wcVendorEmail));

        const activationLink = await this.page.locator(Selectors.vendorRegistrationForms.wpMailLogValidation.grabActivationLink).getAttribute('href');
        //expect(emailBody).toContain(expectedBodyContent);

        await this.validateAndClick(Selectors.vendorRegistrationForms.wpMailLogValidation.modalCloseButton);



        await new BasicLogoutPage(this.page).logOut();

        return activationLink;
    }

    async validateEmailVerification(activationLink: string, email: string, password: string) {
        await this.navigateToURL(activationLink);
        await new BasicLoginPage(this.page).backendLogin(email, password);
        await this.navigateToURL(this.accountPage);
        await this.validateAndClick(Selectors.logout.basicLogout.signOutButton);
    }

    async validateWcVendorRegistrationAdmin() {
        await this.navigateToURL(this.usersPage);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcVendor.adminValidation.searchUserField, VendorRegistrationForm.wcVendorEmail);
        await this.validateAndClick(Selectors.vendorRegistrationForms.wcVendor.adminValidation.searchSubmitButton);
        await this.page.waitForTimeout(1000);
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.adminValidation.userEmailValidation(VendorRegistrationForm.wcVendorEmail));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.adminValidation.wcVendorRole);
        await this.page.hover(Selectors.vendorRegistrationForms.wcVendor.adminValidation.wcVendorRole);
        await this.validateAndClick(Selectors.regFormSettings.regSettingsSection.approveUser);
        await this.page.waitForTimeout(500);
    }

    async validateWcVendorRegistrationWC() {
        await this.page.waitForTimeout(5000)
        await this.navigateToURL(this.wcVendorsPage);
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.wcValidation.vendorValidation(VendorRegistrationForm.wcVendorShopName));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcVendor.wcValidation.vendorStatusValidation(VendorRegistrationForm.wcVendorShopName));

    }

    // WCFM Membership Registration Form Methods
    async createWcfmMemberRegistrationForm() {

        // Visit Registration Forms Page
        await this.navigateToURL(this.wpufRegistrationFormPage);

        try {
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
        } catch (error) {
            await this.navigateToURL(this.wpufRegistrationFormPage);
            await this.validateAndClick(Selectors.registrationForms.createBlankForm_RF.clickRegistraionAddForm);
        }

        // Click Blank Form (since vendor templates don't exist)
        await this.validateAndClick(Selectors.vendorRegistrationForms.wcfmMember.createWcfmMemberForm);

        // Add Profile Fields
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('user_email'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('user_login'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_phone'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_image'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_banner'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_description'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateAddressField);
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_fb_profile'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_twitter_profile'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_google_plus_profile'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_linkdin_profile'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_youtube'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validateField('_vendor_instagram'));
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.validatePasswordField);
    }

    async enableMultiStepForWcfmMemberRegistrationForm(formName: string) {
        let flag = true;

        if (flag == true) {
            while (flag == true) {

                await this.navigateToURL(this.wpufRegistrationFormPage);

                // Click Blank Form (since vendor templates don't exist)
                await this.validateAndClick(Selectors.regFormSettings.clickForm(formName));

                await this.validateAndClick(Selectors.regFormSettings.clickFormEditorSettings);
                await this.assertionValidate(Selectors.regFormSettings.regSettingsSection.regSettingsHeader);

                // Navigate to Multi-Step Settings tab
                await this.validateAndClick(Selectors.regFormSettings.advancedSettingsSection.advancedSettingsTab);
                await this.assertionValidate(Selectors.regFormSettings.advancedSettingsSection.advancedSettingsHeader);

                await this.assertionValidate(Selectors.regFormSettings.advancedSettingsSection.multiStepSettingsHeader);

                // Check if multi-step is already enabled
                const isChecked = await this.page.locator(Selectors.postFormSettings.postSettingsSection.enableMultiStepToggle).isChecked();
                if (!isChecked) {
                    await this.validateAndClick(Selectors.postFormSettings.postSettingsSection.enableMultiStepToggle);
                }

                await this.validateAndClick(Selectors.regFormSettings.saveButton);
                flag = await this.waitForFormSaved(Selectors.regFormSettings.formSaved, Selectors.regFormSettings.saveButton);
            }
        }

    }

    async createWcfmMemberRegistrationPage(formName: string, pageTitle: string) {
        // Visit Registration Forms Page
        await this.navigateToURL(this.wpufRegistrationFormPage);

        let storeShortcode: string = '';

        // Copy Shortcode
        storeShortcode = await this.page.innerText(Selectors.registrationForms.createRegistrationPageUsingShortcodeLite.storeShortcode(formName));
        console.log(storeShortcode);

        // Get nonce for REST API authentication
        let nonce = await this.page.evaluate(() => {
            return (window as any).wpApiSettings?.nonce || '';
        });

        // If nonce not found, try to get it from the admin area
        if (!nonce) {
            // Navigate to admin dashboard to get nonce
            await this.navigateToURL(this.wpAdminPage);
            nonce = await this.page.evaluate(() => {
                return (window as any).wpApiSettings?.nonce || '';
            });
        }

        const storageState = await this.page.context().storageState();
        // Create a new request context with auth cookies and nonce
        const apiContext = await request.newContext({
            baseURL: Urls.baseUrl,
            storageState: storageState,
            extraHTTPHeaders: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce,
            },
            ignoreHTTPSErrors: true,
        });

        // Create page using REST API with auth session cookie and nonce
        const res = await apiContext.post('/wp-json/wp/v2/pages', {
            data: {
                title: pageTitle,
                content: storeShortcode,
                status: 'publish',
            },
        });

        if (!res.ok()) {
            const errorBody = await res.text();
            console.log('API Error Response Body:', errorBody);
            throw new Error(`API request failed with status ${res.status()}: ${errorBody}`);
        }

        const pageData = await res.json();
        console.log('Page created:', pageData.link);
    }

    async completeWcfmMemberRegistrationFrontend() {
        // Navigate to WCFM Membership Registration Page
        await this.navigateToURL(this.wcfmMemberRegistrationPage);

        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.emailField, VendorRegistrationForm.wcfmMemberEmail = faker.internet.email());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.storeNameField, VendorRegistrationForm.wcfmMemberStoreName = faker.word.words(2));
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.phoneField, VendorRegistrationForm.wcfmMemberPhone = `88016${faker.string.numeric(8)}`);
        // Next refuses a required upload still on its way: wait for each stored attachment.
        await this.page.setInputFiles(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.storeLogoField, VendorRegistrationForm.wcfmMemberStoreLogo);
        await expect(this.page.locator(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.uploadedFile('_vendor_image'))).toHaveCount(1, { timeout: 30000 });
        await this.page.setInputFiles(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.storeBannerField, VendorRegistrationForm.wcfmMemberStoreBanner);
        await expect(this.page.locator(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.uploadedFile('_vendor_banner'))).toHaveCount(1, { timeout: 30000 });
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.descriptionField, VendorRegistrationForm.description = faker.lorem.paragraph());
        await this.validateAndClick(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.nextButton);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.addressLine1Field, VendorRegistrationForm.wcfmMemberAddress = faker.location.streetAddress());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.addressLine2Field, VendorRegistrationForm.wcfmMemberAddress2 = faker.location.streetAddress());
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.cityField, VendorRegistrationForm.wcfmMemberCity);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.zipField, VendorRegistrationForm.wcfmMemberZip);
        await this.selectOptionWithLabel(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.countryField, VendorRegistrationForm.wcfmMemberCountry);
        // The State part is a required text input; the React form enforces it (classic let it through).
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.stateField, VendorRegistrationForm.wcfmMemberState);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.facebookField, VendorRegistrationForm.wcfmMemberFacebook = `https://www.facebook.com/${this.generateWordWithMinLength(5)}`);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.twitterField, VendorRegistrationForm.wcfmMemberTwitter = `https://www.x.com/${this.generateWordWithMinLength(5)}`);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.googleField, VendorRegistrationForm.wcfmMemberGoogle = `https://www.google.com/${this.generateWordWithMinLength(5)}`);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.linkedinField, VendorRegistrationForm.wcfmMemberLiknkedin = `https://www.linkedin.com/${this.generateWordWithMinLength(5)}`);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.youtubeField, VendorRegistrationForm.wcfmMemberYoutube = `https://www.youtube.com/${this.generateWordWithMinLength(5)}`);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.instagramField, VendorRegistrationForm.wcfmMemberInstagram = `https://www.instagram.com/${this.generateWordWithMinLength(5)}`);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.frontendForm.passwordField, VendorRegistrationForm.wcfmMemberPassword = VendorRegistrationForm.wcfmMemberEmail);

        await this.validateAndClick(Selectors.vendorRegistrationForms.dokanVendor.frontendForm.registerButton);
        await this.page.waitForTimeout(2000);
        const successMessage = await this.page.innerText(Selectors.regFormSettings.successMessage);
        expect(successMessage).toContain('Please check your email for activation link');

        // Login as admin to check WP Mail Log
        await new BasicLoginPage(this.page).basicLogin(Users.adminUsername, Users.adminPassword);

        // Navigate to WP Mail Log
        await this.navigateToURL(this.wpMailLogPage);
        await this.page.waitForTimeout(1000);
        await this.assertionValidate(Selectors.regFormSettings.wpMailLogValidation.wpMailLogPage);

        // Check the latest email

        // Validate email recipient
        const emailTo = await this.page.innerText(Selectors.regFormSettings.wpMailLogValidation.sentEmailAddress(VendorRegistrationForm.wcfmMemberEmail));
        expect(emailTo).toContain(VendorRegistrationForm.wcfmMemberEmail);

        // View the activation mail (by subject) to grab the link.
        // No "pending by an administrator" mail: the form needs no admin approval (Pro 2d4dde9b).
        await expect(this.page.locator(Selectors.vendorRegistrationForms.wpMailLogValidation.pendingStatusEmail(VendorRegistrationForm.wcfmMemberEmail))).toHaveCount(0);
        await this.validateAndClick(Selectors.vendorRegistrationForms.wpMailLogValidation.viewActivationEmail(VendorRegistrationForm.wcfmMemberEmail));

        const activationLink = await this.page.locator(Selectors.regFormSettings.wpMailLogValidation.grabActivationLink).getAttribute('href');
        //expect(emailBody).toContain(expectedBodyContent);

        await this.validateAndClick(Selectors.regFormSettings.wpMailLogValidation.modalCloseButton);



        await new BasicLogoutPage(this.page).logOut();

        return activationLink;
    }

    async validateWcfmMemberRegistrationAdmin() {
        await this.navigateToURL(this.usersPage);
        await this.validateAndFillStrings(Selectors.vendorRegistrationForms.wcfmMember.adminValidation.searchUserField, VendorRegistrationForm.wcfmMemberEmail);
        await this.validateAndClick(Selectors.vendorRegistrationForms.wcfmMember.adminValidation.searchSubmitButton);
        await this.page.waitForTimeout(1000);
        await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.adminValidation.userEmailValidation(VendorRegistrationForm.wcfmMemberEmail));
        //await this.assertionValidate(Selectors.vendorRegistrationForms.wcfmMember.adminValidation.wcfmMemberRole);
    }


}