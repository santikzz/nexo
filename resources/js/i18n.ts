import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import * as z from 'zod';

import { setDefaultOptions } from 'date-fns';
import { es as esLocale } from 'date-fns/locale/es';
import { enUS as enLocale } from 'date-fns/locale/en-US';

import en from './locales/en.json';
import es from './locales/es.json';

i18n.use(initReactI18next).init({
    lng: localStorage.getItem('lang') || 'es',
    fallbackLng: 'es',
    resources: {
        en: en,
        es: es,
    },
    // ns: ['common'],
    // defaultNS: 'common',
    interpolation: {
        escapeValue: false,
    },
});

// change zod locale hook
export const updateZodLocale = (lang: string) => {
    // console.log('Updating Zod locale to:', lang);
    switch (lang) {
        case 'es':
            z.config(z.locales.es());
            break;
        case 'en':
            z.config(z.locales.en());
            break;
        default:
            z.config(z.locales.es());
    }
};

// change date-fns locale hook
export const updateDateFnsLocale = (lang: string) => {
    // console.log('Updating date-fns locale to:', lang);
    switch (lang) {
        case 'es':
            setDefaultOptions({ locale: esLocale });
            break;
        case 'en':
            setDefaultOptions({ locale: enLocale });
            break;
        default:
            setDefaultOptions({ locale: esLocale });
    }
};

// change i18n lang hook
export function changeLanguage(lang: string) {
    i18n.changeLanguage(lang);
    localStorage.setItem('lang', lang);

    // update zod locale
    updateZodLocale(lang);

    // update date-fns locale
    updateDateFnsLocale(lang);
}

// init zod locale
updateZodLocale(i18n.language);

// init date-fns locale
updateDateFnsLocale(i18n.language);

// export const t = (key: string, options?: any) => i18n.t(key, options);
globalThis.t = (key: string, options?: any) => i18n.t(key, options) as string;

export default i18n;

/*

    [-] Example Usage:
    import { t } from './i18n';                   // import the t function on the componen header instead of redefining the i18n instance 
    const title = t('common:hello_world');                  // use the t function to get the translated string

    [-] Change Language
    use changeLanguage('es') to change language (only applies to client side)
    and stores the preference in localStorage
    
    [-] Date Formatting
    date-fns locale is automatically configured based on the current language
    All date formatting functions (format, formatDistance, etc.) will use the correct locale
    Example: format(new Date(), 'MMMM yyyy') will output "Febrero 2026" in Spanish

    [-] Interpolation Example:
    { "common.welcome_user": "Welcome, {{name}}!" } 
    t('common:welcome_user', { name: 'John' });  ->  "Welcome, John!"

*/
