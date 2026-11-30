/** Tokens do design system ChronoTask. As cores vêm de variáveis CSS (claro/escuro) em chronotask.src.css. */
const t = (name) => `rgb(var(--ct-${name}) / <alpha-value>)`;

module.exports = {
  darkMode: 'class',
  content: ['./assets/js/**/*.js', './templates/**/*.php'],
  theme: {
    extend: {
      colors: {
        surface: t('surface'),
        'surface-container-lowest': t('surface-lowest'),
        'surface-container-low': t('surface-low'),
        'surface-container-high': t('surface-high'),
        'on-surface': t('on-surface'),
        'on-surface-variant': t('on-surface-variant'),
        'outline-variant': t('outline-variant'),
        primary: t('primary'),
        'on-primary': t('on-primary'),
        'primary-container': t('primary-container'),
        secondary: t('secondary'),
        'secondary-container': t('secondary-container'),
        tertiary: t('tertiary'),
        'tertiary-container': t('tertiary-container'),
        error: t('error'),
        'error-container': t('error-container'),
      },
      // Escala de raio (design system): controles 10px, cartões 14px, painéis/modais 18px.
      borderRadius: { none: '0', sm: '0.375rem', DEFAULT: '0.5rem', md: '0.5rem', lg: '0.625rem', xl: '0.875rem', '2xl': '1.125rem', '3xl': '1.5rem', full: '9999px' },
      // Movimento: durações curtas e curvas suaves, usadas em toda a UI.
      transitionDuration: { DEFAULT: '150ms', fast: '100ms', base: '160ms', slow: '240ms' },
      transitionTimingFunction: { DEFAULT: 'cubic-bezier(0.2, 0, 0, 1)', out: 'cubic-bezier(0.16, 1, 0.3, 1)' },
      fontFamily: {
        headline: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
        body: ['Inter', 'system-ui', 'sans-serif'],
      },
    },
  },
};
