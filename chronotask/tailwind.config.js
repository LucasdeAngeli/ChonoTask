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
      fontFamily: {
        headline: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
        body: ['Inter', 'system-ui', 'sans-serif'],
      },
    },
  },
};
