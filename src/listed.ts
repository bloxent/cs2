/**
 * "Paper, Purpur", with the comma of the language. In Arabic each keeps its own direction, or "#css/lead" loses its # to the other end,
 * and the list as a whole says that it runs from the right: as an item of another list it has no letter of its own to tell by.
 */
export const listed = (all: string[], locale: string) => {
    if (!locale.startsWith('ar')) return all.join(locale.startsWith('zh') ? '、' : ', ');
    return all.length ? `\u2067${all.map((one) => `\u2068${one}\u2069`).join('، ')}\u2069` : '';
};
