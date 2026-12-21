# T15 · Two languages everywhere: the translation foundation

Read `04-language.md`, section "Two languages", first. This task builds the foundation and proves
it on two finished screens. Converting the other screens comes in later slices.

## Steps

1. **Laravel side.**
    - Add `lang/en.json` and `lang/fr.json`. Publish the framework language files for `fr`
      (validation, auth, pagination) with `php artisan lang:publish` and add the French versions.
    - The person's `locale` (already in their profile) sets `App::setLocale()` on every request
      through a middleware. For the client portal, it uses the client user's locale.
    - Allowed locales live in `config/app.php` (`available_locales` => `['en', 'fr']`). Regional
      forms such as `fr-FR` or `fr-TG` map to `fr`.
2. **Share translations with React.**
    - Inertia shares the current locale and the translations the page needs: the JSON file, cached
      per locale with a `global:` cache key that is cleared on deploy.
    - Keep it small. If the full JSON grows past about 200 KB, split it by module.
3. **The `t()` helper** in `resources/js/lib/i18n.ts`:
    - `t('Legal entities')` and `t('Next number for :type', { type })`, with replacement as in
      Laravel;
    - a plural form, `tc('{0} No accounts|{1} :count account|[2,*] :count accounts', n)`, with the
      same syntax as Laravel's `trans_choice`;
    - a hook, `useT()`.
    - Missing keys show the English key, never a blank, and print a console warning only in
      development.
4. **Language switch.** In the user menu, add "Language: English / Français". It saves the
   profile locale and reloads the page in place. Dates and money already follow it through
   `useFormat()`.
5. **Two-name data.**
    - Ledger accounts and pack accounts already have `name_fr` / `name_en` (see
      `domains/syscohada-core-accounts.csv`). Show the name in the person's language, falling back
      to the other one.
    - Use the official English SYSCOHADA names where the CSV has them. Where an English name is
      missing, leave the French one and list it in the report as "needs the official English term".
      Never invent one.
6. **Proof on finished screens.** Convert every visible text to `t()` / `__()` on:
    - Legal entities (`Modules/Access/resources/js/Pages/access/entities.tsx` and its components);
    - Numbering (`Modules/Access/resources/js/Pages/access/numbering.tsx` and its components);
    - Country rules (`Modules/Jurisdictions/resources/js/**`);
    - the staff sidebar labels (`resources/js/components/workspace/staff-navigation.ts`);
    - the client sidebar labels (`Modules/Portal/resources/js/Components/ClientShell.tsx`).
      Write the French in natural, plain French, the same tone as 04 (short, sentence case).
7. **Tests.**
    - A Pest test: a French user gets French text on Legal entities, and an English user gets
      English.
    - A test that every key used in the converted files exists in both `en.json` and `fr.json`. This
      can be a small script under `scripts/agent/` that the checks run.

## Done when

- The five converted areas read fully in both languages.
- No hard-coded user-visible text is left in them.
- Accounts show in the person's language.
- All checks pass.
