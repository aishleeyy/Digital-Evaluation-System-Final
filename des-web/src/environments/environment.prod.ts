/**
 * Production build defaults (used automatically by `ng build --configuration production` via the
 * fileReplacements entry in angular.json). Set this to wherever the Laravel API is actually
 * deployed before building for production.
 */
export const environment = {
  production: true,
  apiBaseUrl: 'https://api.your-des-domain.example/api',
};
