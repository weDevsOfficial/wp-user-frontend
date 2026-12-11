// `@wpuf/frontend-kit` in the store tests: the REST calls and the confirm dialog, as jest mocks.
module.exports = {
    confirmDialog: jest.fn(),
    api: {
        getAccount: jest.fn(),
        getAccountPosts: jest.fn(),
        deleteAccountPost: jest.fn(),
        getDashboardPosts: jest.fn(),
        deleteDashboardPost: jest.fn(),
        getDirectoryMembers: jest.fn(),
        getDirectoryMember: jest.fn(),
        getDirectoryTab: jest.fn(),
    },
};
