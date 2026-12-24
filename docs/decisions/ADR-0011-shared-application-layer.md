# ADR-0011 — Shared application layer for web and API controllers

- **Status:** Accepted (approved by the product owner on 2026-12-24)
- **Date:** 2026-12-24

## Context
With the hybrid architecture (ADR-0002), every business operation can be triggered from two entry points: an Inertia controller and an API controller. If validation, rules or authorisation live in controllers, they will be duplicated and will drift apart. The product owner also asked to avoid unnecessary abstractions.

## Options considered
1. **Logic in controllers.** Duplicated across web and API. ✘
2. **One "service" class per module** (`ProjectService` with `create`, `update`, `activate`, `close` …). Common, but these classes grow into large god-objects with many dependencies, and are hard to test one operation at a time.
3. **Repository + service + DTO layers for everything.** Heavy ceremony that duplicates what Eloquent already provides. ✘
4. **Laravel-native building blocks, each with one job**, plus domain services only where logic is genuinely shared across several operations.

## Decision
Option 4:

| Concern | Building block | Shared by web and API? |
|---|---|---|
| Input validation | **FormRequest** (one class per operation, e.g. `StoreProjectRequest`). Laravel returns a redirect with errors for Inertia, and **422 JSON** for API requests, automatically | ✔ Same class |
| Authorisation (action) | **Policy** (`ProjectPolicy@update`), called in the FormRequest `authorize()` or the controller | ✔ |
| Authorisation (data) | **Query scopes** (`Project::visibleTo($user)`) | ✔ |
| Business operation (write) | **Action** class with one `handle()` method (`CreateProject`, `ActivateProject`, `EnrolHousehold`). Runs in a DB transaction, enforces business rules, fires events | ✔ |
| Business rule violation | **Domain exception** (`ProjectNotActive`, `DuplicateReceipt`). Rendered as a flash/validation error on the web, and as **409/422 JSON** in the API, by one exception mapping in `bootstrap/app.php` | ✔ |
| Lists, filters, sorting | **Query class** (`ProjectIndexQuery`), built on `spatie/laravel-query-builder` with an allow-list of filters and sorts, always starting from `visibleTo($user)` | ✔ Same filters on web tables and the API |
| Calculations spanning operations | **Domain service** only where justified (`EntitlementCalculator`, `IndicatorEngine`, `BlindIndexer`) | ✔ |
| Field masking / reveal | **`FieldAccess`** service (ADR-0006) | ✔ |
| Output | **Web:** Inertia props (shape free to change with the UI). **API:** versioned `V1` API Resources (a stable contract) | ✘ Deliberately separate |

Controllers contain **no business logic**. A typical pair:

```php
// Web
public function store(StoreProjectRequest $request, CreateProject $createProject)
{
    $project = $createProject->handle($request->user(), $request->validated());
    return to_route('projects.show', $project)->with('success', __('Project created.'));
}

// API v1
public function store(StoreProjectRequest $request, CreateProject $createProject)
{
    $project = $createProject->handle($request->user(), $request->validated());
    return ProjectResource::make($project)->response()->setStatusCode(201);
}
```

**Rule against unnecessary abstraction:** no interface without a second implementation, no repository wrapper around Eloquent, and no DTO class where `$request->validated()` is enough. A typed DTO is introduced only when an Action is called from three or more places with differing inputs (e.g. web, API and the import pipeline).

## Consequences
- ✔ One place for each rule. Web and API behaviour stays identical, which **parity tests** run the same scenario through both channels to prove.
- ✔ Small, focused classes that are easy to unit-test and to explain in a code review.
- ✔ Seeders, imports and queued jobs reuse the same Actions (as required for demo data, ADR-0007).
- ✘ More small files than a service-per-module approach. Accepted for clarity.
- ✘ The FormRequest serves both channels, so its messages must be translatable and must not assume a UI.
