# Learn the module pattern by creating a folder

[Application map](Application-map.md) · [Media source](../Modules/Media) · [Media roadmap](Media.md) · [Schema](database/10-shared-media-library.md)

Start with one question. **When I create a folder called Brand, how does the system know where to put it and who can open it?** Follow the same operation through the running application and the source code. The example creates actual database records. It does not store file contents yet.

## Run the exercise

1. Complete [local setup](Setup.md). Register a practice user and verify the email. Keep the local application open and use another terminal in the Laravel root.
2. Replace the example address below with that verified user's address. Run the command once. Each invocation creates another isolated practice organisation, active membership and internal library. The command is available only in local and testing environments.

~~~sh
php artisan media:demo learner@example.com
php artisan route:list --path=media
~~~

3. Open **Media** in the sidebar. Choose the studio library. Enter **Brand** and click **Create and open**. Create **Photography** inside Brand. Use **Up one level** to return.
4. Try **PHOTOGRAPHY** in Brand. Expect a duplicate-name error beside the input. Return to the library root and create **Photography** there. This succeeds because its parent is different.
5. Copy the library URL. In another browser profile, register and verify a second account. Its library list is empty. Opening the copied URL should return 404 so an outsider cannot distinguish a protected library from a missing one.
6. If you use the practice account for deletion tests, its membership protects it from deletion. Use a separate, disposable account without memberships for that scenario.

## Where Laravel connects the module

[Nwidart](https://nwidart.github.io/laravel-modules/start-here/introduction/) discovers the enabled module from [module.json](../Modules/Media/module.json) and loads [MediaServiceProvider](../Modules/Media/app/Providers/MediaServiceProvider.php). Its `boot()` loads the module migrations and routes, maps MediaLibrary to a policy and registers the [practice command](../Modules/Media/app/Console/CreateDemoLibrary.php) locally. Laravel core still provides the shared Inertia application, authenticated layout and common controls; there is no extra web server or second login.

The [sidebar](../resources/js/components/app-sidebar.tsx) links to `media.index`. The [Vite configuration](../vite.config.ts) generates typed URL functions with Wayfinder. The [Inertia application](../resources/js/app.tsx) discovers module pages and supplies the shared authenticated layout. Keep the server component name and the page filename aligned, including lowercase spelling on Linux.

| Route name | HTTP | What the browser receives |
|---|---|---|
| `media.index` | `GET /media` | [Library list](../Modules/Media/resources/js/Pages/media/index.tsx) with just the owner’s library IDs and titles |
| `media.show` | `GET /media/{library}/{folder?}` | [Folder page](../Modules/Media/resources/js/Pages/media/show.tsx) with the current parent, 24 children per page and the creation capability |
| `media.store` | `POST /media/{library}/folders` | Redirect to the new folder or validation feedback. Authenticated, verified, rate-limited to 30 attempts per minute |

## Follow a write

For a library whose ID is 4, use `POST /media/4/folders`. To create Brand at the root the form sends the following fields. The browser does not choose who created the record or which organisation owns it.

~~~json
{
  "name": "Brand",
  "parent_id": null
}
~~~

~~~mermaid
sequenceDiagram
    participant UI as React
    participant HTTP as Laravel HTTP
    participant Action as CreateFolder
    participant DB as Database
    UI->>HTTP: Submit name and parent
    HTTP->>HTTP: Bind library and authorize
    HTTP->>HTTP: Validate fields and build FolderName
    HTTP->>Action: Actor, library, name, parent
    Action->>DB: Lock library and owner membership
    Action->>Action: Recheck permission
    Action->>DB: Check parent and insert folder
    alt Duplicate sibling
        DB-->>Action: Unique constraint error
        Action-->>HTTP: DuplicateFolder
        HTTP-->>UI: Show field error
    else Created
        DB-->>Action: Commit folder
        Action-->>HTTP: Return model
        HTTP-->>UI: Redirect to folder
        UI->>HTTP: Fetch authorised children
    end
~~~

Open the files below in order in VS Code. For debugging, put a breakpoint in each named method and repeat the exercise.

| Step | File and method | What to observe |
|---|---|---|
| 1 | [CreateFolderForm](../Modules/Media/resources/js/Components/media/create-folder-form.tsx) | `useForm` holds the entered name and the current parent’s ID. `store.url(libraryId)` builds the URL. A failed submission keeps the text |
| 2 | [Routes](../Modules/Media/routes/web.php) | Laravel applies web session and CSRF middleware, authentication, email verification, numeric route matching, implicit model binding and throttling |
| 3 | [StoreFolderRequest](../Modules/Media/app/Http/Requests/StoreFolderRequest.php) | `authorize()` checks the bound library before `rules()` accepts name and parent. Forged organisation, library and author fields are prohibited |
| 4 | [MediaLibraryPolicy](../Modules/Media/app/Policies/MediaLibraryPolicy.php) | Both `view` and `createFolder` require a verified account and active owner membership. A denied check returns 404 |
| 5 | [LibraryController](../Modules/Media/app/Http/Controllers/LibraryController.php) | `store()` converts HTTP values into an actor, library, FolderName and optional parent. The controller converts business errors into field errors |
| 6 | [FolderName](../Modules/Media/app/Classes/FolderName.php) | Trim whitespace, reject empty names, dot paths, slashes and control characters, and enforce the 180-character limit |
| 7 | [CreateFolder](../Modules/Media/app/Actions/CreateFolder.php) | `handle()` reloads and locks the library, locks the membership, rechecks the permission, scopes the parent, assigns the next sibling position and saves. Rechecking protects calls made outside HTTP |
| 8 | [MediaLibrary](../Modules/Media/app/Models/MediaLibrary.php) and [MediaFolder](../Modules/Media/app/Models/MediaFolder.php) | Eloquent maps one library to many folders. The creator is the verified owner’s **membership ID**, which can differ from their user ID |
| 9 | [Migration](../Modules/Media/database/migrations/2026_12_17_000002_create_media_libraries_and_folders.php) | PostgreSQL enforces scoped references and sibling uniqueness even during concurrent submissions. The action converts the named unique violation to [DuplicateFolder](../Modules/Media/app/Exceptions/DuplicateFolder.php) |
| 10 | [Browser page](../Modules/Media/resources/js/Pages/media/show.tsx) | The redirect fetches new server data. React shows the current folder and the authorized actions |

## Follow a read

[OwnedLibraries](../Modules/Media/app/Queries/OwnedLibraries.php) finds libraries whose owner membership is active, belongs to the current user and matches the library’s organisation. The policy reuses this scope.

[BrowseFolders](../Modules/Media/app/Queries/BrowseFolders.php) authorizes the library first and looks up the requested parent through its folder relation. It filters trashed rows, orders by position and ID and paginates siblings. Only the ID and name of each child are sent. The server also returns `canCreate` so the interface can hide the form if the user lacks that ability.

For a local database, compare the visible tree with this read-only query. Substitute the library number printed by the command. Keep database access in development tools.

~~~sql
SELECT l.title, f.id, f.name, p.name AS parent_name,
       f.position, f.created_by AS membership_id
FROM media_libraries AS l
JOIN media_folders AS f ON f.library_id = l.id
LEFT JOIN media_folders AS p ON p.id = f.parent_id
WHERE l.id = 4 AND f.trashed_at IS NULL
ORDER BY f.parent_id, f.position, f.id;
~~~

The PostgreSQL index `media_active_folder` treats two null parent IDs as the same root for uniqueness. It compares lowercase names among non-trashed siblings. The test SQLite version uses a different expression for nulls and has more limited Unicode case folding. Use PostgreSQL for final acceptance.

## Verify the example

~~~sh
npm run build:ssr
vendor/bin/pest tests/Unit/Media
vendor/bin/pest tests/Feature/Workspace/Media
composer ci:check
~~~

On Windows without a shell that runs Composer shims, use `php vendor/bin/pest` for the two test commands. See [name tests](../tests/Unit/Media/FolderNameTest.php) and [HTTP tests](../tests/Feature/Workspace/Media/LibraryTest.php). The [CI workflow](../.github/workflows/tests.yml) exercises PostgreSQL in a disposable database. Run rollback exercises only on a disposable copy because rolling this migration back drops both Media tables.

## Your first extension

A useful second exercise is renaming a folder. Add a separate `renameFolder` policy, `RenameFolderRequest`, `RenameFolder` action, PATCH route and inline form. Reuse FolderName and the unique index. Scope the folder through its library, lock it and preserve its ID, parent and children. Test duplicate siblings, a suspended member, a forged library and the unchanged child links. No schema change is needed.

Before enabling general uploads, implement explicit grants, quarantine, scanning and record-level access as described in [the Media plan](Media.md). The example currently grants access only to the active owner. Even a colleague in the same organisation cannot see the folders.
