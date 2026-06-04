# Plan: debug-registration-metadata
- Status: completed
- Created: 2026-06-04
- Session ID: 019e92ba

## Goal
Debug and fix metadata display bug in the registration table.

## Summary
Investigated metadata display bug in registration table. Found the active `+datos` popup is rendered in `resources/views/livewire/registration/table.blade.php` (not `resources/views/components/registrations/table.blade.php`). Cause: Laravel array cast can return a string when the DB JSON column contains a JSON-encoded string like `"{\"cantidad\":\"8\"}"`, so the Blade `is_array($registration->metadata)` guard skipped rendering. Fixed by normalizing `$metadata` in the Blade view — decoding a string-encoded JSON value to an associative array before checking and displaying it.

## Tasks
- [x] Task 1: Locate the view rendering the `+datos` popup
- [x] Task 2: Identify root cause of missing metadata display
- [x] Task 3: Apply fix — normalize `$metadata` in the Blade view

## Validation
- [x] Metadata popup renders correctly for records with valid JSON metadata
