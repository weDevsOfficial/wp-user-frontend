import { test } from '@playwright/test';
import { faker } from '@faker-js/faker';
import { WpufApi } from '../../pages/api/WpufApi';
import { createAdminAppPassword } from '../../utils/wpEnvCli';

/**
 * REST API tests for the WPUF `wpuf/v1` namespace (no browser).
 *
 * @Test_Scenarios : [REST API — wpuf/v1]
 * @Test_AP0002 : GET /wpuf_form returns the form list with expected schema
 * @Test_AP0003 : GET /wpuf_subscription/count returns counts
 * @Test_AP0004 : GET /subscription-settings returns settings
 * @Test_AP0006 : POST /wpuf_subscription with a bad payload is rejected
 * @Test_AP0008 : POST /wpuf_subscription with "#" in the name is rejected
 * @Test_AP0010 : POST /subscription-settings with a bad hex color is rejected (400)
 * @Test_AP0011 : DELETE /wpuf_subscription/{invalid-id} is rejected
 * @Test_AP0012 : GET /wpuf_subscription/count/{status} returns a count
 * @Test_AP0013 : XSS payload in a pack title is sanitized on store
 * @Test_AP0014 : GET /wpuf_form pagination contract (per_page/page echoed, capped)
 * @Test_AP0015 : GET /wpuf_form?s=<no-match> returns an empty result (search applied)
 */

let api: WpufApi;

test.beforeAll(async () => {
    // Mint an admin Application Password for Basic auth.
    const appPassword = createAdminAppPassword();
    api = await WpufApi.create(appPassword);
});

test.afterAll(async () => {
    await api?.dispose();
});

test.describe('WPUF REST API (wpuf/v1)', () => {
    test('AP0002 : GET /wpuf_form returns the form list with expected schema', { tag: ['@Lite', '@API', '@Test_AP0002'] }, async () => {
        await api.validateFormsList();
    });

    test('AP0003 : GET /wpuf_subscription/count returns counts', { tag: ['@Lite', '@API', '@Test_AP0003'] }, async () => {
        await api.validateSubscriptionCount();
    });

    test('AP0004 : GET /subscription-settings returns settings', { tag: ['@Lite', '@API', '@Test_AP0004'] }, async () => {
        await api.validateSubscriptionSettings();
    });

    test('AP0006 : POST /wpuf_subscription with a bad payload is rejected', { tag: ['@Lite', '@API', '@Test_AP0006'] }, async () => {
        await api.validateBadCreatePayloadRejected();
    });

    test('AP0008 : POST /wpuf_subscription with "#" in the name is rejected', { tag: ['@Lite', '@API', '@Test_AP0008'] }, async () => {
        await api.validateSubscriptionNameWithHashRejected();
    });

    test('AP0010 : POST /subscription-settings with a bad hex color is rejected (400)', { tag: ['@Lite', '@API', '@Test_AP0010'] }, async () => {
        await api.validateInvalidColorRejected();
    });

    test('AP0011 : DELETE /wpuf_subscription/{invalid-id} is rejected', { tag: ['@Lite', '@API', '@Test_AP0011'] }, async () => {
        await api.validateDeleteInvalidIdRejected();
    });

    test('AP0012 : GET /wpuf_subscription/count/{status} returns a count', { tag: ['@Lite', '@API', '@Test_AP0012'] }, async () => {
        await api.validateSubscriptionCountByStatus('publish');
    });

    test('AP0013 : XSS payload in a pack title is sanitized on store', { tag: ['@Lite', '@API', '@Test_AP0013'] }, async () => {
        await api.validateXssTitleSanitized('XSS' + faker.string.alphanumeric(6));
    });

    test('AP0014 : GET /wpuf_form pagination contract', { tag: ['@Lite', '@API', '@Test_AP0014'] }, async () => {
        await api.validateFormsPagination();
    });

    test('AP0015 : GET /wpuf_form search with no match returns empty', { tag: ['@Lite', '@API', '@Test_AP0015'] }, async () => {
        await api.validateFormsSearchNoMatch('zznomatch' + faker.string.alphanumeric(8));
    });
});
