import * as dotenv from 'dotenv';
dotenv.config({ quiet: true });
import { expect, request, type Page } from '@playwright/test';
import { Selectors } from './selectors';
import { Base } from './base';
import { faker } from '@faker-js/faker';
import { DownloadsForm, PostForm, ProductForm, Urls } from '../utils/testData';
import { BUILDER_URL } from '../utils/builderUrl';
import { deleteFormsByTitle } from '../utils/wpEnvCli';
//import { TestData } from '../tests/testdata';

export class PostFormPage extends Base {

    constructor(page: Page) {
        super(page);
    }


    /**********************************/
    /******* @Post Forms *************/
    /********************************/

    //BlankForm
    async createBlankFormPostForm(newPostName: string) {

        // Drop any same-named form left by an earlier run, or every later
        // "open the form called X" locator hits a strict-mode violation.
        deleteFormsByTitle(newPostName);

        //Visit Post Form Page
        await this.navigateToURL(this.wpufPostFormPage);

        // Wait for form list to load and click on the form
        try {
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        } catch (error) {
            await this.navigateToURL(this.wpufPostFormPage);
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        };

        //Click Blank Form
        await this.page.waitForSelector(Selectors.postForms.createBlankForm_PF.clickBlankForm);
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickBlankForm);

        //EnterName
        // The new form route creates the form, then switches to its edit URL:
        // reloading before that would create a second (empty "Sample Form").
        await this.page.waitForURL(BUILDER_URL, { timeout: 30000 }).catch(() => {});
        await this.page.reload();
        //Click Form Name Box
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.editNewFormName);
        //Enter Form Name
        await this.validateAndFillStrings(Selectors.postForms.createBlankForm_PF.enterNewFormName, newPostName);
        //Click Tick/Confirm button
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.confirmNewNameTickButton);

    }


    //PresetForm
    async createPresetPostForm(newPostName: string) {
        //Visit Post Form Page
        await this.navigateToURL(this.wpufPostFormPage);

        // Wait for form list to load and click on the form
        try {
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        } catch (error) {
            await this.navigateToURL(this.wpufPostFormPage);
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        };

        //ClickPostForm
        //Templates 
        //Click Preset Form  
        await this.validateAndClick(Selectors.postForms.createPreset_PF.clickPresetForm);

        //EnterName
        // The new form route creates the form, then switches to its edit URL:
        // reloading before that would create a second (empty "Sample Form").
        await this.page.waitForURL(BUILDER_URL, { timeout: 30000 }).catch(() => {});
        await this.page.reload();
        //Click Form Name Box
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.editNewFormName);
        //Enter Form Name
        await this.validateAndFillStrings(Selectors.postForms.createBlankForm_PF.enterNewFormName, newPostName);
        //Click Tick/Confirm button
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.confirmNewNameTickButton);

    }


    //PresetForm
    async createPresetPostFormWithGuestEnabled(newPostName: string) {
        //Visit Post Form Page
        await this.navigateToURL(this.wpufPostFormPage);

        // Wait for form list to load and click on the form
        try {
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        } catch (error) {
            await this.navigateToURL(this.wpufPostFormPage);
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        };

        //ClickBlankForm
        //Templates 
        //Hover over - Blank Form
        // await this.page.waitForSelector(Selectors.postForms.createPreset_PF.hoverPresetForm);
        // await this.page.hover(Selectors.postForms.createPreset_PF.hoverPresetForm);
        //Click Preset Form  
        await this.validateAndClick(Selectors.postForms.createPreset_PF.clickPresetForm);

        //EnterName
        //Click Form Name Box
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.editNewFormName);
        //Enter Form Name
        await this.validateAndFillStrings(Selectors.postForms.createBlankForm_PF.enterNewFormName, newPostName);
        //Click Tick/Confirm button
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.confirmNewNameTickButton);
        //Click Form Editor again - to handle Shortcode tooltip
        await this.validateAndClick(Selectors.postForms.formSettings.clickFormEditor);

        //Enabled Guest Post Submission
        //Click Form Settings
        await this.validateAndClick(Selectors.postForms.formSettings.clickFormEditorSettings);
        //Click Submission Restrictions
        //await this.validateAndClick(Selectors.postForms.formSettings.clickSubmissionRestriction);
        //Enable Guest Post Submission
        await this.validateAndClick(Selectors.postForms.formSettings.setPostPermission);
        await this.validateAndClick(Selectors.postForms.formSettings.enableGuestPost);
        //Enter Guest Details
        await this.validateAndClick(Selectors.postForms.formSettings.enterGuestDetails);
        //Enter Name Label
        await this.validateAndFillStrings(Selectors.postForms.formSettings.enterNameLabel, 'Guest Name');
        //Enter Email Label
        await this.validateAndFillStrings(Selectors.postForms.formSettings.enterEmailLabel, 'Guest Email');
        //Save Form Settings
        await this.validateAndClick(Selectors.postForms.formSettings.saveFormSettings);

        //Return
        //Form Editor Page
        await this.validateAndClick(Selectors.postForms.formSettings.clickFormEditor);

        //Save Form Settings
        await this.validateAndClick(Selectors.postForms.formSettings.saveFormSettings);

    }

    //PresetForm
    async createProductPostForm() {
        //Visit Post Form Page
        await this.navigateToURL(this.wpufPostFormPage);

        // Wait for form list to load and click on the form
        try {
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        } catch (error) {
            await this.navigateToURL(this.wpufPostFormPage);
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        };

        //ClickPostForm
        //Templates 
        //Click Product Form  
        await this.validateAndClick(Selectors.postForms.createProduct_PF.clickProductForm);

        //EnterName
        // The new form route creates the form, then switches to its edit URL:
        // reloading before that would create a second (empty "Sample Form").
        await this.page.waitForURL(BUILDER_URL, { timeout: 30000 }).catch(() => {});
        await this.page.reload();
        //Click Form Name Box
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.editNewFormName);
        // Save Form: a form fresh from a template has nothing unsaved, so Save stays
        // disabled ("No changes to save") and no "saved" toast comes.
        const unchanged = await this.isUnchangedSave(this.page.locator(Selectors.postForms.formSettings.saveFormSettings));
        await this.validateAndClick(Selectors.postForms.formSettings.saveFormSettings);
        // Confirm Save
        if (!unchanged) {
            await this.assertionValidate(Selectors.postForms.formSettings.validateFormSettingsSaved);
        }

    }

    async createDownloadsPostForm() {
        //Visit Post Form Page
        await this.navigateToURL(this.wpufPostFormPage);

        // Wait for form list to load and click on the form
        try {
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        } catch (error) {
            await this.navigateToURL(this.wpufPostFormPage);
            await this.validateAndClick(Selectors.postForms.createBlankForm_PF.clickPostAddForm);;
        };
        //ClickPostForm
        //Templates 
        //Click Product Form  
        await this.validateAndClick(Selectors.postForms.createDownloads_PF.clickDownloadsForm);
        //EnterName
        // The new form route creates the form, then switches to its edit URL:
        // reloading before that would create a second (empty "Sample Form").
        await this.page.waitForURL(BUILDER_URL, { timeout: 30000 }).catch(() => {});
        await this.page.reload();
        //Click Form Name Box
        await this.validateAndClick(Selectors.postForms.createBlankForm_PF.editNewFormName);
        // Save Form: a form fresh from a template has nothing unsaved, so Save stays
        // disabled ("No changes to save") and no "saved" toast comes.
        const unchanged = await this.isUnchangedSave(this.page.locator(Selectors.postForms.formSettings.saveFormSettings));
        await this.validateAndClick(Selectors.postForms.formSettings.saveFormSettings);
        // Confirm Save
        if (!unchanged) {
            await this.assertionValidate(Selectors.postForms.formSettings.validateFormSettingsSaved);
        }

    }

    /******* @Create Post > FrontEnd **********/

    async createPostFE() {
        //Go to Accounts page - FrontEnd
        await this.navigateToURL(this.postHerePage);

        //Post Form process
        //Enter Post Title
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postTitleFormsFE, PostForm.title = faker.word.words(2));
        console.log(PostForm.title);
        await this.page.waitForTimeout(1000);
        //Enter Post Description
        await this.fillRichEditor(Selectors.postForms.postFormsFrontendCreate.postDescriptionFormsFE1, Selectors.postForms.postFormsFrontendCreate.postDescriptionFormsFE2, PostForm.description = faker.lorem.sentence(1));
        console.log(PostForm.description);
        //Enter Excerpt
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postExcerptFormsFE, PostForm.excerpt = faker.lorem.sentence(1));
        console.log(PostForm.excerpt);
        //Add Featured Photo
        await this.page.setInputFiles(Selectors.postForms.postFormsFrontendCreate.featuredPhotoFormsFE, PostForm.featuredImage);
        await this.page.waitForLoadState('domcontentloaded', { timeout: 10000 });
        await this.assertionValidate(Selectors.postForms.postFormsFrontendCreate.uploads('1'));
        //Select Category
        await this.selectOptionWithLabel(Selectors.postForms.postFormsFrontendCreate.categorySelectionFormsFE, PostForm.category);
        //Enter Tags
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postTagsFormsFE, PostForm.tags);
        //Enter Text
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postTextFormsFE, PostForm.text = faker.lorem.sentence(1));
        console.log(PostForm.text);
        //Enter Textarea
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postTextareaFormsFE, PostForm.textarea = faker.lorem.sentence(1));
        console.log(PostForm.textarea);
        //Enter Dropdown
        await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postDropdownFormsFE, PostForm.dropdown);
        //Enter Multi Select (redesigned into a custom widget over a hidden native select)
        await this.selectMultiSelectByValue(Selectors.postForms.postFormsFrontendCreate.postMultiSelectFormsFE, PostForm.multiSelect);
        //Enter Radio
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postRadioFormsFE);
        //Enter Checkbox
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postCheckboxFormsFE);
        //Enter Website URL
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postWebsiteUrlFormsFE, PostForm.websiteUrl = faker.internet.url());
        console.log(PostForm.websiteUrl);
        //Enter Email Address
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postEmailAddressFormsFE, PostForm.emailAddress = faker.internet.email());
        console.log(PostForm.emailAddress);
        //Enter Image Upload
        await this.page.setInputFiles(Selectors.postForms.postFormsFrontendCreate.postImageUploadFormsFE, PostForm.imageUpload);
        await this.page.waitForLoadState('domcontentloaded', { timeout: 10000 });
        await this.assertionValidate(Selectors.postForms.postFormsFrontendCreate.uploads('2'));
        //Enter Repeat Field
        //Enter Date / Time
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postDateTimeFormsFE.dateTimeSelect);
        await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postDateTimeFormsFE.selectYear, '2024');
        await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postDateTimeFormsFE.selectMonth, '7');
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postDateTimeFormsFE.selectDay);
        //Enter Time Field
        await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postTimeFieldFormsFE, PostForm.time);
        //Enter File Upload
        await this.page.setInputFiles(Selectors.postForms.postFormsFrontendCreate.postFileUploadFormsFE, PostForm.uploadFile);
        await this.page.waitForLoadState('domcontentloaded', { timeout: 10000 });
        await this.assertionValidate(Selectors.postForms.postFormsFrontendCreate.uploads('3'));
        //Enter Country List
        await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postCountryListFormsFE, 'BD');
        //Enter Numeric Field
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postNumericFieldFormsFE, PostForm.numeric);
        //Enter Phone Field
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postPhoneFieldFormsFE.countryContainer);
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postPhoneFieldFormsFE.countrySelect);
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postPhoneFieldFormsFE.phoneNumber, PostForm.phoneNumber = `016${faker.string.numeric(8)}`);
        PostForm.phoneNumber = '+88' + PostForm.phoneNumber;
        console.log(PostForm.phoneNumber);
        //Enter Address Field
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postAddressFieldFormsFE.addressLine1, PostForm.addressLine1 = faker.location.streetAddress());
        console.log(PostForm.addressLine1);
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postAddressFieldFormsFE.addressLine2, PostForm.addressLine2 = faker.location.secondaryAddress());
        console.log(PostForm.addressLine2);
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postAddressFieldFormsFE.city, PostForm.city);
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postAddressFieldFormsFE.zip, PostForm.zip);
        await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postAddressFieldFormsFE.country, 'BD');
        await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postAddressFieldFormsFE.state, 'BD-13');
        //Enter Google Maps (optional — only fillable once Google Maps JS renders the search box)
        await this.fillStringIfAvailable(Selectors.postForms.postFormsFrontendCreate.postGoogleMapsFormsFE, PostForm.googleMaps = 'Dhaka, Bangladesh');
        //await this.page.keyboard.press('Enter');
        //Enter Embed
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postEmbedFormsFE, PostForm.embed = faker.internet.url());
        console.log(PostForm.embed);
        //Enter Terms and Conditions
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postTermsAndConditionsFormsFE);
        //Enter Ratings
        //await this.selectOptionWithValue(Selectors.postForms.postFormsFrontendCreate.postRatingsFormsFE, PostForm.ratings = '5');
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.postRatingStarsFormsFE);
        console.log(PostForm.ratings);
        // Math Captcha (the React field shows "…" until its question loads)
        const mc = Selectors.postForms.postFormsFrontendCreate.postMathCaptchaFormsFE;
        await expect.poll(async () => `${await this.page.textContent(mc.operand1)} ${await this.page.textContent(mc.operand2)}`, { timeout: 30000 }).toMatch(/^\s*\d+\s+\d+\s*$/);
        const operand1 = await this.page.textContent(Selectors.postForms.postFormsFrontendCreate.postMathCaptchaFormsFE.operand1);
        const operand2 = await this.page.textContent(Selectors.postForms.postFormsFrontendCreate.postMathCaptchaFormsFE.operand2);
        const operator = await this.page.textContent(Selectors.postForms.postFormsFrontendCreate.postMathCaptchaFormsFE.operator);
        let result: number;
        switch (operator) {
            case '+':
                result = Number(operand1) + Number(operand2);
                break;
            case '-':
            case '−':
                result = Number(operand1) - Number(operand2);
                break;
            case 'X':
                result = Number(operand1) * Number(operand2);
                break;
            case '×':
            case 'x':
                result = Number(operand1) * Number(operand2);
                break;
            case '/':
                result = Number(operand1) / Number(operand2);
                break;
            default:
                throw new Error('Invalid operator');
        }
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postMathCaptchaFormsFE.mathCaptcha, result.toString());
        //Create Post
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.submitPostFormsFE);
    }

    //Validate Post Created
    async validatePostCreated() {
        //Validate Post Submitted
        await this.checkElementText(Selectors.postForms.postFormsFrontendCreate.validatePostSubmitted(PostForm.title), PostForm.title);
    }

    //Validate Entered Data
    async validateEnteredData() {
        //Validate Post Title
        await this.checkElementText(Selectors.postForms.postFormData.title(PostForm.title), PostForm.title);
        //Validate Post Description
        await this.checkElementText(Selectors.postForms.postFormData.description(PostForm.description), PostForm.description);
        //Validate Featured Image
        expect(await this.page.isVisible(Selectors.postForms.postFormData.featuredImage)).toBeTruthy();
        //Validate Category
        await this.checkElementText(Selectors.postForms.postFormData.category, PostForm.category);
        //Validate Tags
        await this.checkElementText(Selectors.postForms.postFormData.tags, PostForm.tags);
        //Validate Text
        await this.checkElementText(Selectors.postForms.postFormData.text, PostForm.text);
        //Validate Textarea
        await this.checkElementText(Selectors.postForms.postFormData.textarea, PostForm.textarea);
        //Validate Dropdown
        await this.checkElementText(Selectors.postForms.postFormData.dropdown, PostForm.dropdown);
        //Validate Multi Select
        await this.checkElementText(Selectors.postForms.postFormData.multiSelect, PostForm.multiSelect);
        //Validate Radio
        await this.checkElementText(Selectors.postForms.postFormData.radio, PostForm.radio);
        //Validate Checkbox
        await this.checkElementText(Selectors.postForms.postFormData.checkbox, PostForm.checkbox);
        //Validate Website URL
        await this.checkElementText(Selectors.postForms.postFormData.websiteUrl, PostForm.websiteUrl);
        //Validate Email Address
        await this.checkElementText(Selectors.postForms.postFormData.emailAddress, PostForm.emailAddress);
        //Validate Image Upload
        expect(await this.page.isVisible(Selectors.postForms.postFormData.imageUpload)).toBe(true);
        //Validate Date / Time
        await this.checkElementText(Selectors.postForms.postFormData.dateTime(PostForm.date), PostForm.date);
        //Validate Time Field
        await this.checkElementText(Selectors.postForms.postFormData.timeField(PostForm.time), PostForm.time);
        //Validate File Upload
        expect(await this.page.isVisible(Selectors.postForms.postFormData.fileUpload)).toBe(true);
        //Validate Country List
        await this.checkElementText(Selectors.postForms.postFormData.countryList(PostForm.countryList), PostForm.countryList);
        //Validate Numeric Field
        await this.checkElementText(Selectors.postForms.postFormData.numericField, PostForm.numeric);
        //Validate Phone Field
        await this.checkElementText(Selectors.postForms.postFormData.phoneField(PostForm.phoneNumber), PostForm.phoneNumber);
        //Validate Address Line 1
        await this.checkElementText(Selectors.postForms.postFormData.addressLine1(PostForm.addressLine1), PostForm.addressLine1);
        //Validate Address Line 2
        await this.checkElementText(Selectors.postForms.postFormData.addressLine2(PostForm.addressLine2), PostForm.addressLine2);
        //Validate City
        await this.checkElementText(Selectors.postForms.postFormData.city(PostForm.city), PostForm.city);
        //Validate Zip
        await this.checkElementText(Selectors.postForms.postFormData.zip(PostForm.zip), PostForm.zip);
        //Validate Country
        await this.checkElementText(Selectors.postForms.postFormData.country(PostForm.country), PostForm.country);
        //Validate State
        await this.checkElementText(Selectors.postForms.postFormData.state(PostForm.state), PostForm.state);
        //Validate Embed
        await this.checkElementText(Selectors.postForms.postFormData.embed, PostForm.embed);
        //Validate Ratings
        await this.checkElementText(Selectors.postForms.postFormData.ratings, PostForm.ratings);
        await this.navigateToURL(this.accountPage);
        await this.validateAndClick(Selectors.logout.basicLogout.signOutButton);
        console.log("Signed Out");
    }

    //Create Page with Shortcode
    async createPageWithShortcode(shortcode: string, pageTitle: string) {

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

        // Create page using REST API with auth session cookie and nonce
        const res = await apiContext.post('/wp-json/wp/v2/pages', {
            data: {
                title: pageTitle,
                content: shortcode,
                status: 'publish',
            },
        });

        // Debug: Log response details
        console.log('API Response Status:', res.status());
        //console.log('API Response Headers:', await res.headersArray());

        if (!res.ok()) {
            const errorBody = await res.text();
            console.log('API Error Response Body:', errorBody);
            throw new Error(`API request failed with status ${res.status()}: ${errorBody}`);
        }

        const pageData = await res.json();
        console.log('Page created:', pageData.link);

    }

    //Create Page with Shortcode general
    async createPageWithShortcodeGeneral(shortcode: string, pageTitle: string) {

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

        // Create page using REST API with auth session cookie and nonce
        const res = await apiContext.post('/wp-json/wp/v2/pages', {
            data: {
                title: pageTitle,
                content: shortcode,
                status: 'publish',
            },
        });

        // Debug: Log response details
        console.log('API Response Status:', res.status());
        //console.log('API Response Headers:', await res.headersArray());

        if (!res.ok()) {
            const errorBody = await res.text();
            console.log('API Error Response Body:', errorBody);
            throw new Error(`API request failed with status ${res.status()}: ${errorBody}`);
        }

        const pageData = await res.json();
        console.log('Page created:', pageData.link);

    }

    async createGuestPostFE() {
        let guestName: string;
        let guestEmail: string;
        //Go to Accounts page - FrontEnd
        await this.navigateToURL(Urls.baseUrl + '/guestpostform/');

        //Post Form process
        //Enter Guest Name
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.guestName, guestName = faker.person.fullName());
        console.log(guestName);
        //Enter Guest Email
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.guestEmail, guestEmail = faker.internet.email());
        console.log(guestEmail);
        //Enter Post Title
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postTitleFormsFE, PostForm.title = faker.word.words(2));
        console.log(PostForm.title);
        await this.page.waitForTimeout(1000);
        //Enter Post Description
        await this.fillRichEditor(Selectors.postForms.postFormsFrontendCreate.postDescriptionFormsFE1, Selectors.postForms.postFormsFrontendCreate.postDescriptionFormsFE2, PostForm.description = faker.lorem.sentence(1));
        console.log(PostForm.description);
        //Enter Excerpt
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postExcerptFormsFE, PostForm.excerpt = faker.lorem.sentence(1));
        console.log(PostForm.excerpt);
        //Add Featured Photo
        await this.page.setInputFiles(Selectors.postForms.postFormsFrontendCreate.featuredPhotoFormsFE, PostForm.featuredImage);
        await this.page.waitForTimeout(500);
        //Select Category
        await this.selectOptionWithLabel(Selectors.postForms.postFormsFrontendCreate.categorySelectionFormsFE, PostForm.category);
        //Enter Tags
        await this.validateAndFillStrings(Selectors.postForms.postFormsFrontendCreate.postTagsFormsFE, PostForm.tags);
        //Create Post
        await this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.submitPostFormsFE);
    }

    //Validate Post Created
    async validateGuestPostCreated() {
        //Validate Post Submitted
        await this.checkElementText(Selectors.postForms.postFormsFrontendCreate.validatePostSubmitted(PostForm.title), PostForm.title);
    }

    async setupForWooProduct() {
        //Visit WOO Pages
        await this.navigateToURL(this.productBrandPage);
        //Click Add New Page
        await this.validateAndFillStrings(Selectors.postForms.productPostForm.addBrand, 'Apple');
        await this.validateAndClick(Selectors.postForms.productPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);
        //Visit WOO Pages
        await this.navigateToURL(this.productCategoryPage);
        //Check if the Welcome Modal is visible
        await this.validateAndFillStrings(Selectors.postForms.productPostForm.addCategory, 'Electronics');
        await this.validateAndClick(Selectors.postForms.productPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);
        //Visit WOO Pages
        await this.navigateToURL(this.productTagPage);
        //Check if the Welcome Modal is visible
        await this.validateAndFillStrings(Selectors.postForms.productPostForm.addTag, 'Smartphone');
        await this.validateAndClick(Selectors.postForms.productPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);
        //Visit WOO Pages
        await this.navigateToURL(this.productAttributePage);
        //Enter Page Title
        await this.validateAndFillStrings(Selectors.postForms.productPostForm.addAttribute, 'Color');
        await this.validateAndClick(Selectors.postForms.productPostForm.saveAttribute);
        await this.page.waitForTimeout(1000);
        //Configure Attribute Terms
        await this.validateAndClick(Selectors.postForms.productPostForm.configureAttributeTerms);
        await this.validateAndFillStrings(Selectors.postForms.productPostForm.addAttributeTerms, 'Red');
        await this.validateAndClick(Selectors.postForms.productPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);
        await this.validateAndFillStrings(Selectors.postForms.productPostForm.addAttributeTerms, 'Blue');
        await this.validateAndClick(Selectors.postForms.productPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);

    }

    async setupForEDDProduct() {
        await this.navigateToURL(this.eddCatPage);

        await this.validateAndFillStrings(Selectors.postForms.eddPostForm.addCategory, 'plugins');
        await this.validateAndClick(Selectors.postForms.eddPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);

        await this.navigateToURL(this.eddTagPage);

        await this.validateAndFillStrings(Selectors.postForms.eddPostForm.addTag, 'wpuf');
        await this.validateAndClick(Selectors.postForms.eddPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);

        await this.validateAndFillStrings(Selectors.postForms.eddPostForm.addTag, 'wpuf-pro');
        await this.validateAndClick(Selectors.postForms.eddPostForm.saveSubmit);
        await this.page.waitForTimeout(1000);
    }

    async createProductFE() {
        //Go to Accounts page - FrontEnd
        await this.navigateToURL(this.addProductPage);

        //Post Form process
        //Enter Product Name
        await this.validateAndFillStrings(Selectors.postForms.productFrontendCreate.productTitleFE, ProductForm.title);
        await this.selectOptionWithLabel(Selectors.postForms.productFrontendCreate.selectCategory, ProductForm.category);
        await this.page.waitForTimeout(1000);
        await this.fillRichEditor(Selectors.postForms.productFrontendCreate.productDescription1, Selectors.postForms.productFrontendCreate.productDescription2, ProductForm.description = faker.lorem.sentence(1));
        await this.validateAndFillStrings(Selectors.postForms.productFrontendCreate.productExcerpt, ProductForm.excerpt = faker.lorem.sentence(1));
        await this.validateAndFillStrings(Selectors.postForms.productFrontendCreate.productRegularPrice, ProductForm.regularPrice);
        await this.validateAndFillStrings(Selectors.postForms.productFrontendCreate.productSalePrice, ProductForm.salePrice);
        await this.page.setInputFiles(Selectors.postForms.productFrontendCreate.productImage, ProductForm.productImage);
        await this.page.waitForTimeout(2000);
        await this.assertionValidate(Selectors.postForms.productFrontendCreate.uploads('1'));
        await this.page.setInputFiles(Selectors.postForms.productFrontendCreate.productImageGallery, ProductForm.imageGallery1);
        await this.page.waitForTimeout(2000);
        await this.assertionValidate(Selectors.postForms.productFrontendCreate.uploads('2'));
        await this.page.setInputFiles(Selectors.postForms.productFrontendCreate.productImageGallery, ProductForm.imageGallery2);
        await this.page.waitForTimeout(2000);
        await this.assertionValidate(Selectors.postForms.productFrontendCreate.uploads('3'));
        await this.selectOptionWithValue(Selectors.postForms.productFrontendCreate.catalogVisibility, ProductForm.catalogVisibility);
        await this.validateAndFillStrings(Selectors.postForms.productFrontendCreate.purchaseNote, ProductForm.purchaseNote = faker.lorem.sentence(1));
        await this.validateAndClick(Selectors.postForms.productFrontendCreate.enableReviews);
        await this.validateAndClick(Selectors.postForms.productFrontendCreate.downloadable);
        await this.page.waitForTimeout(1000);
        await this.selectOptionWithLabel(Selectors.postForms.productFrontendCreate.selectBrand, ProductForm.brand);
        await this.selectOptionWithLabel(Selectors.postForms.productFrontendCreate.selectType, ProductForm.type);
        await this.selectOptionWithLabel(Selectors.postForms.productFrontendCreate.selectVisibility, ProductForm.visibility);
        await this.page.waitForTimeout(1000);
        await this.selectOptionWithLabel(Selectors.postForms.productFrontendCreate.selectTag, ProductForm.tag);
        await this.selectOptionWithValue(Selectors.postForms.productFrontendCreate.selectShippingClass, ProductForm.shippingClass);
        await this.selectOptionWithLabel(Selectors.postForms.productFrontendCreate.selectColor, ProductForm.color);
        await this.validateAndClick(Selectors.postForms.productFrontendCreate.createProduct);
        await this.page.waitForTimeout(1000);
    }

    async createDownloadsFE() {
        //Go to Accounts page - FrontEnd
        await this.navigateToURL(this.addDownloadsPage);

        //Post Form process
        //Enter Product Name
        await this.validateAndFillStrings(Selectors.postForms.downloadsFrontendCreate.downloadsTitleFE, DownloadsForm.title);
        await this.selectOptionWithLabel(Selectors.postForms.downloadsFrontendCreate.downloadCategory, DownloadsForm.category);
        await this.page.waitForTimeout(1000);
        await this.fillRichEditor(Selectors.postForms.downloadsFrontendCreate.downloadsDescription1, Selectors.postForms.downloadsFrontendCreate.downloadsDescription2, DownloadsForm.description = faker.lorem.sentence(1));
        await this.validateAndFillStrings(Selectors.postForms.downloadsFrontendCreate.downloadsExcerpt, DownloadsForm.excerpt = faker.lorem.sentence(1));
        await this.validateAndFillStrings(Selectors.postForms.downloadsFrontendCreate.downloadsRegularPrice, DownloadsForm.regularPrice);
        await this.page.setInputFiles(Selectors.postForms.downloadsFrontendCreate.downloadsImage, DownloadsForm.downloadsImage);
        await this.page.waitForTimeout(2000);
        await this.assertionValidate(Selectors.postForms.downloadsFrontendCreate.uploads('1'));
        await this.validateAndFillStrings(Selectors.postForms.downloadsFrontendCreate.purchaseNote, DownloadsForm.purchaseNote = faker.lorem.sentence(1));
        await this.page.setInputFiles(Selectors.postForms.downloadsFrontendCreate.downloadableFiles, DownloadsForm.downloadableFiles);
        await this.page.waitForTimeout(2000);
        await this.assertionValidate(Selectors.postForms.downloadsFrontendCreate.uploads('2'));
        await this.waitForLoading();
        //await this.selectOptionWithLabel(Selectors.postForms.downloadsFrontendCreate.downloadsTag, DownloadsForm.tags);
        await this.validateAndClick(Selectors.postForms.downloadsFrontendCreate.createDownloads);
        await this.page.waitForTimeout(1000);
    }

    async validateProductCreated() {
        //Validate Product Submitted
        await this.checkElementText(Selectors.postForms.postFormsFrontendCreate.validatePostSubmitted(ProductForm.title), ProductForm.title);
    }

    async validateDownloadsCreated() {
        //Validate Product Submitted
        await this.checkElementText(Selectors.postForms.postFormsFrontendCreate.validatePostSubmitted(DownloadsForm.title), DownloadsForm.title);
    }

    async validateEnteredProductData() {
        //Validate Product Title
        await this.checkElementText(Selectors.postForms.productFormData.title(ProductForm.title), ProductForm.title);
        //Validate Product Description
        await this.checkElementText(Selectors.postForms.productFormData.description(ProductForm.description), ProductForm.description);
        //Validate Product Excerpt
        await this.checkElementText(Selectors.postForms.productFormData.excerpt, ProductForm.excerpt);
        // images
        await this.assertionValidate(Selectors.postForms.productFormData.featuredImage);
        await this.assertionValidate(Selectors.postForms.productFormData.galleryImage('1'));
        await this.assertionValidate(Selectors.postForms.productFormData.galleryImage('2'));
        await this.assertionValidate(Selectors.postForms.productFormData.galleryImage('3'));
        //Validate Product Regular Price
        await this.checkElementText(Selectors.postForms.productFormData.regularPrice, ProductForm.regularPrice);
        //Validate Product Sale Price
        await this.checkElementText(Selectors.postForms.productFormData.salePrice, ProductForm.salePrice);
        //Validate Product Featured Image
        expect(await this.page.isVisible(Selectors.postForms.productFormData.featuredImage)).toBeTruthy();
        //Validate Product Category
        await this.checkElementText(Selectors.postForms.productFormData.category, ProductForm.category);
        //Validate Product Tags
        await this.checkElementText(Selectors.postForms.productFormData.tags, ProductForm.tags);
        //Validate Product Brand
        await this.checkElementText(Selectors.postForms.productFormData.brand, ProductForm.brand);
        //Validate Product Reviews
        await this.assertionValidate(Selectors.postForms.productFormData.reviews);
    }

    async validateEnteredProductDataBE() {

        await this.navigateToURL(this.productsPage);
        //Validate Product Title
        await this.validateAndClick(Selectors.postForms.productFormData.productTitle(ProductForm.title));
        //Validate Product Type
        const type = await this.page.getAttribute(
            Selectors.postForms.productFormData.type(ProductForm.type),
            'selected'
        );
        if (type === 'selected') {
            console.log('\x1b[32m%s\x1b[0m', `✅ Validated type field`);
        } else {
            throw new Error(`Type validation failed`);
        }
    }

    async validateEnteredDownloadsData() {
        //Validate Product Title
        await this.checkElementText(Selectors.postForms.downloadsFormData.title(DownloadsForm.title), DownloadsForm.title);
        //Validate Product Description
        await this.checkElementText(Selectors.postForms.downloadsFormData.description(DownloadsForm.description), DownloadsForm.description);
        // images
        await this.assertionValidate(Selectors.postForms.downloadsFormData.downloadsImage);
        //Validate Product Purchase Button
        await this.assertionValidate(Selectors.postForms.downloadsFormData.purchaseButton);
    }

    async validateEnteredDownloadsDataBE() {
        // The block editor's "Welcome to the editor" guide can open MORE than once: for a user
        // with no saved editor preferences (fresh after the RS0001 reset), WP re-hydrates
        // preferences asynchronously during load and resets welcomeGuide to true, re-opening
        // the guide after it was dismissed. Any one-shot close races that. A locator handler
        // dismisses it whenever it appears before an action. Scoped to this check (finally):
        // other specs click the guide's close button themselves and must still see it.
        const welcomeGuide = this.page.locator('.edit-post-welcome-guide');
        await this.page.addLocatorHandler(welcomeGuide, async () => {
            await this.page.evaluate(() => (window as any).wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
        });
        try {
            await this.navigateToURL(this.downloadsPage);
            //Validate Product Title
            await this.validateAndClick(Selectors.postForms.downloadsFormData.titleBE(DownloadsForm.title));
            // The welcome guide shows once per user: close it when it opens, go on when it does not.
            await this.dismissEditorModals();
            //Validate Product Price — the edd_price input renders correct-but-hidden inside a
            //collapsed price panel, so assert it is present (value is encoded in the selector)
            //rather than visible (which would hang the full test timeout).
            await this.validateAttached(Selectors.postForms.downloadsFormData.price(DownloadsForm.regularPrice));
            //Validate Product Excerpt (same reason — presence, not visibility)
            await this.validateAttached(Selectors.postForms.downloadsFormData.excerpt(DownloadsForm.excerpt));
            //Validate Product Category
            await this.validateAndClick(Selectors.postForms.downloadsFormData.clickDownload);
            await this.page.waitForTimeout(300);
            // The panel toggles and the editor remembers it open: open it only when closed.
            const categories = this.page.locator(Selectors.postForms.downloadsFormData.clickCategory).first();
            await categories.waitFor();
            if ('true' !== await categories.getAttribute('aria-expanded')) {
                await categories.click();
            }
            await this.assertionValidate(Selectors.postForms.downloadsFormData.categoryBE(DownloadsForm.category));
            //Validate Product Tags
            //await this.validateAndClick(Selectors.postForms.downloadsFormData.clickTag);
            //await this.assertionValidate(Selectors.postForms.downloadsFormData.tagBE(DownloadsForm.tags));
        } finally {
            await this.page.removeLocatorHandler(welcomeGuide);
        }
    }

    /*****************************************************************/
    /********** @Frontend post management (dashboard) ****************/
    /*** Edit + delete a post from the account "Posts" tab. Closes  ***/
    /*** the section-2 gap: post edit round-trip and delete had no  ***/
    /*** coverage (PFS edits post *status*, not field data).        ***/
    /*** Locators detected via Playwright MCP.                       ***/
    /*****************************************************************/

    // Navigate to the account "Posts" tab, tolerating a transient ERR_ABORTED that
    // occurs when a just-submitted post-update redirect is still settling (the
    // pending navigation aborts the fresh goto). Retry once after it lands.
    async openPostsDashboard() {
        try {
            await this.navigateToURL(this.accountPostsPage);
        } catch (error) {
            await this.page.waitForTimeout(1000);
            await this.navigateToURL(this.accountPostsPage);
        }
        await this.page.reload();
    }

    // Edit the user's first dashboard post: capture its current title, open the
    // Edit form, change the title, and submit the update. Returns the old title.
    async editFirstPostFromDashboard(newTitle: string): Promise<string> {
        await this.openPostsDashboard();
        const oldTitle = ((await this.page.locator(Selectors.postForms.dashboardManage.allPostTitles).first().textContent()) || '').trim();
        await this.validateAndClick(Selectors.postForms.dashboardManage.editLinkForPost(oldTitle));
        // Same post form in edit mode — overwrite the title and save the update.
        await this.page.locator(Selectors.postForms.postFormsFrontendCreate.postTitleFormsFE).fill(newTitle);
        // The post form carries a Math Captcha field. Its submit handler calls
        // preventDefault() and silently aborts until the equation is answered, so
        // the update never persists unless we solve it first (creation does the
        // same). No-op when the form has no captcha.
        await this.solveMathCaptchaIfPresent();
        // Wait for the save itself: the React form saves over REST without a page load,
        // so a navigation right after the click could cancel it (classic posts to admin-ajax).
        const [saved] = await Promise.all([
            this.page.waitForResponse((r) => 'POST' === r.request().method() && /wpuf\/v1\/forms\/\d+\/submissions|admin-ajax\.php/.test(r.url()) && !/heartbeat|math_captcha_refresh/.test(r.request().postData() || ''), { timeout: 60000 }),
            this.validateAndClick(Selectors.postForms.postFormsFrontendCreate.submitPostFormsFE),
        ]);
        // On a rejection, show what was read and what the form sent (captcha answer + token).
        const sent = (saved.request().postData() || '').match(/"wpuf_math_captcha(?:_token)?":"[^"]*"/g) || [];
        expect(saved.ok(), `post update failed: ${await saved.text().catch(() => '')} | captcha read ${this.lastCaptcha} | sent ${sent.join(' ')}`).toBe(true);
        // Let any post-update redirect settle before returning.
        await this.page.waitForLoadState('load').catch(() => {});
        console.log('\x1b[32m%s\x1b[0m', `✅ Edited post "${oldTitle}" -> "${newTitle}"`);
        return oldTitle;
    }

    // Solve the WPUF Math Captcha when the form shows one. Reads the equation
    // operands/operator, computes the answer, and fills the captcha input. Safe to
    // call on forms without a captcha — it returns early when the field is absent
    // or hidden.
    lastCaptcha = '';

    async solveMathCaptchaIfPresent() {
        const captcha = Selectors.postForms.postFormsFrontendCreate.postMathCaptchaFormsFE;
        const input = this.page.locator(captcha.mathCaptcha);
        if ((await input.count()) === 0 || !(await input.first().isVisible())) {
            return;
        }
        // The React field loads its question from the server and shows "…" until then.
        await expect.poll(async () => `${await this.page.textContent(captcha.operand1)} ${await this.page.textContent(captcha.operand2)}`, { timeout: 30000 }).toMatch(/^\s*\d+\s+\d+\s*$/);
        const operand1 = await this.page.textContent(captcha.operand1);
        const operand2 = await this.page.textContent(captcha.operand2);
        const operator = await this.page.textContent(captcha.operator);
        let result: number;
        switch (operator) {
            case '+':
                result = Number(operand1) + Number(operand2);
                break;
            case '-':
            case '−':
                result = Number(operand1) - Number(operand2);
                break;
            case 'X':
            case '×':
            case 'x':
                result = Number(operand1) * Number(operand2);
                break;
            case '/':
                result = Number(operand1) / Number(operand2);
                break;
            default:
                throw new Error(`Invalid math captcha operator: ${operator}`);
        }
        this.lastCaptcha = `${operand1} ${operator} ${operand2} = ${result}`;
        await this.validateAndFillStrings(captcha.mathCaptcha, result.toString());
    }

    // Assert the edit persisted: the new title is listed and the old one is gone.
    async validatePostEdited(newTitle: string, oldTitle: string) {
        await this.openPostsDashboard();
        await this.assertionValidate(Selectors.postForms.dashboardManage.postTitleCell(newTitle));
        await expect(this.page.locator(Selectors.postForms.dashboardManage.postTitleCell(oldTitle))).toHaveCount(0);
        console.log('\x1b[32m%s\x1b[0m', `✅ Post edit persisted: "${newTitle}" present, "${oldTitle}" gone`);
    }

    // Prove the Math Captcha is actually ENFORCED on submission (gap #18). WPUF's
    // frontend submit handler calls preventDefault() and, when the visible captcha
    // input is unanswered, returns without submitting — so an unanswered edit must
    // NOT persist, and answering the equation must let the same edit through.
    // Operates on the user's first dashboard post and leaves its title unchanged,
    // so a later delete step still matches it.
    async validateMathCaptchaEnforced() {
        const S = Selectors.postForms;
        await this.openPostsDashboard();
        const title = ((await this.page.locator(S.dashboardManage.allPostTitles).first().textContent()) || '').trim();

        // Open the edit form for that post.
        await this.validateAndClick(S.dashboardManage.editLinkForPost(title));

        // --- Negative: type a decoy title, leave the captcha blank, submit. ---
        const decoyTitle = `${title} SHOULD-NOT-SAVE`;
        await this.page.locator(S.postFormsFrontendCreate.postTitleFormsFE).fill(decoyTitle);
        await this.page.locator(S.postFormsFrontendCreate.postMathCaptchaFormsFE.mathCaptcha).fill('');
        await this.validateAndClick(S.postFormsFrontendCreate.submitPostFormsFE);
        // Enforcement is web-first: the handler surfaces the captcha error and does
        // NOT redirect to the success URL.
        await expect(this.page.locator(S.postFormsFrontendCreate.postMathCaptchaFormsFE.error)).toBeVisible();
        expect(this.page.url()).not.toContain('msg=post_updated');

        // Confirm server-side the decoy title did NOT persist (original still shown).
        await this.openPostsDashboard();
        await expect(this.page.locator(S.dashboardManage.postTitleCell(decoyTitle))).toHaveCount(0);
        await expect(this.page.locator(S.dashboardManage.postTitleCell(title))).toBeVisible();
        console.log('\x1b[32m%s\x1b[0m', `✅ Math Captcha enforced: unanswered submit blocked ("${decoyTitle}" not saved)`);

        // --- Positive: reopen, answer the captcha, resubmit the SAME title → success. ---
        await this.validateAndClick(S.dashboardManage.editLinkForPost(title));
        await this.page.locator(S.postFormsFrontendCreate.postTitleFormsFE).fill(title);
        await this.solveMathCaptchaIfPresent();
        await this.validateAndClick(S.postFormsFrontendCreate.submitPostFormsFE);
        await expect(this.page).toHaveURL(/msg=post_updated/, { timeout: 30000 });
        console.log('\x1b[32m%s\x1b[0m', `✅ Math Captcha solved: update succeeded`);
    }

    // Delete a post from the dashboard, auto-accepting the "Are you sure to
    // delete?" confirm dialog, and assert it is removed from the list.
    async deletePostFromDashboard(title: string) {
        await this.openPostsDashboard();
        // Delete on the row, then confirm in the WPUF dialog (no browser confirm any more).
        await this.validateAndClick(Selectors.postForms.dashboardManage.deleteLinkForPost(title));
        await this.validateAndClick(Selectors.postForms.dashboardManage.deleteConfirm);
        await expect(this.page.locator(Selectors.postForms.dashboardManage.postTitleCell(title))).toHaveCount(0, { timeout: 30000 });
        await this.page.reload();
        await expect(this.page.locator(Selectors.postForms.dashboardManage.postTitleCell(title))).toHaveCount(0);
        console.log('\x1b[32m%s\x1b[0m', `✅ Post deleted: "${title}" no longer in dashboard`);
    }
}