import { test, expect } from '@playwright/test';
import { WpufApi } from '../../pages/api/WpufApi';
import { createAdminAppPassword, createUserAppPassword } from '../../utils/wpEnvCli';
import { Users } from '../../utils/testData';

/**
 * REST: the AI model list routes (wpuf/v1/ai-form-builder).
 *
 * @Test_Scenarios : [REST API: AI models]
 * @Test_AM0001 : POST refresh-models is blocked for visitors (401) and non-admins (403)
 * @Test_AM0002 : POST refresh-models answers an admin with { success, message } (models on success)
 * @Test_AM0003 : GET models lists only chat models, each with a provider and token parameter
 */

let api: WpufApi;
let unauth: WpufApi;
let subscriber: WpufApi;

test.beforeAll(async () => {
    api = await WpufApi.create(createAdminAppPassword());
    unauth = await WpufApi.create();
    subscriber = await WpufApi.create(createUserAppPassword(Users.userName), Users.userName);
});

test.afterAll(async () => {
    await api?.dispose();
    await unauth?.dispose();
    await subscriber?.dispose();
});

test.describe('AI models REST', () => {
    test('AM0001 : refresh-models needs an admin', { tag: ['@Lite', '@Test_AM0001'] }, async () => {
        expect((await unauth.post('/ai-form-builder/refresh-models', {}, false)).status()).toBe(401);
        expect((await subscriber.post('/ai-form-builder/refresh-models', {})).status()).toBe(403);
    });

    test('AM0002 : refresh-models answers an admin', { tag: ['@Lite', '@Test_AM0002'] }, async () => {
        const response = await api.post('/ai-form-builder/refresh-models', {});
        const body = await response.json();

        // 400 when no provider key is saved, 200 with the fresh lists otherwise.
        expect([200, 400]).toContain(response.status());
        expect(typeof body.success).toBe('boolean');
        expect(typeof body.message).toBe('string');
        if (body.success) {
            expect(Object.keys(body.models || {}).length).toBeGreaterThan(0);
        }
    });

    test('AM0003 : the model list holds chat models only', { tag: ['@Lite', '@Test_AM0003'] }, async () => {
        const response = await api.get('/ai-form-builder/models');
        const models: Record<string, { provider: string; token_param: string }> = (await response.json()).models;

        expect(response.status()).toBe(200);
        for (const [id, model] of Object.entries(models)) {
            expect(['openai', 'anthropic', 'google'], id).toContain(model.provider);
            expect(model.token_param, id).toBeTruthy();
            expect(id, 'no image, audio or speech models').not.toMatch(/(image|tts|audio|realtime|transcribe)/);
        }
    });
});
