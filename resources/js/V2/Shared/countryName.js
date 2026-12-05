/*
 * W265 MIXXTUNE_COUNTRY_FULL_NAME
 * Reports store the country as a 2-letter code (IN, US, GB). On screen we show the full name (India,
 * United States, United Kingdom). The browser knows the names itself; anything that is not a 2-letter
 * code is shown as it is.
 */
let names = null;

export default function countryName(code) {
    const raw = String(code ?? '').trim();
    if (raw.length !== 2) return raw;
    const upper = raw.toUpperCase();
    if (upper === 'UK') return 'United Kingdom';
    try {
        if (!names) names = new Intl.DisplayNames(['en'], { type: 'region' });
        const name = names.of(upper);
        return name && name !== upper ? name : raw;
    } catch (e) {
        return raw;
    }
}
