Use this checklist as the development scope for the **User Access Control module**.

**1. User directory**

- List users with pagination and search.
- Display name, email, photo, designation, assigned branches, and permission count.
- Show whether the account is inactive, needs access setup, or has access assigned.
- Provide **Create user** and **Manage access** actions.

**2. Create a user**

- Accept the initial name and email.
- Validate the email is unique.
- Require a confirmed initial password when an administrator creates a standalone or employee-linked account; store only its hash and never return it from the API. Email delivery is a separate future onboarding step.
- Create a regular user with:
  - No designation.
  - No assigned branches.
  - No permissions.
- Record the account creation in the activity history.

Creating an account and assigning access remain separate steps.

**3. Provide the access catalog**

Return the available choices in this structure:

```text
Module
  Page
    Permission category
      Actions
```

For example:

```text
Academy
  Courses
    Course records
      View
      Create
      Update
      Delete
    Course stages
      View
      Create
      Update
      Delete
```

The catalog must identify the permissions required to open each page. Pages without registered permissions should appear as unconfigured.

**4. Read a user’s current access**

When the administrator opens **Manage access**, return:

- Personal details for read-only display.
- Current designation.
- Branch access mode: selected branches or all branches.
- Assigned branches.
- Assigned permissions.

**5. Assign or update access**

Allow an active super admin to change only:

- Designation.
- Branch access mode.
- Assigned branches.
- Assigned permissions.

Save these changes together in one database transaction. Support removing permissions, removing branches, and clearing all assignments.

Personal profile fields—name, email, photo, and phone—and password changes must remain protected from the access editor. The initial password is accepted only during account creation.

**6. Validate every access update**

- Confirm the administrator is an active super admin.
- Keep super-admin accounts outside the regular-user access editor.
- Accept only registered permissions.
- Accept only valid, selectable branches.
- Reject duplicate permission or branch selections.
- Validate required page-opening permissions.
- Allow an account to have no permissions or branches.
- Make designation independent of permissions.
- Reject attempts to change protected account fields.

For selected-branch mode, no assigned branches means no access to branch-owned records. All-branch mode includes current and future branches, while action permissions still apply.

**7. Record access history**

Record:

- Which administrator made the change.
- Which user was changed.
- Previous and new designation.
- Permissions added or removed.
- Branch access changes.
- Date and time.

Show this history in the user’s access editor.

**8. Build these API endpoints**

All endpoints below belong under `/api/v1`:

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/users` | List and search users |
| `POST` | `/users` | Create an account |
| `GET` | `/users/access-catalog` | Get the permission hierarchy and branch options |
| `GET` | `/users/{user}/access` | Get current user access |
| `PUT` | `/users/{user}/access` | Save designation, permissions, and branches |
| `GET` | `/users/{user}/access-history` | Get access-change history |

**9. Connect the frontend**

- Replace sample users with API data.
- Load the permission hierarchy from the backend.
- Populate existing selections when opening a user.
- Show loading, validation errors, and save results.
- Review changes before saving.
- Warn before discarding unsaved edits.
- Refresh displayed access after saving.

**10. Verify before completion**

Test that:

- New users receive no automatic access.
- Authorized administrators can assign and remove access.
- Other users cannot call the management APIs.
- Personal profile changes are rejected.
- Invalid permissions and branches are rejected.
- A failed save leaves all previous assignments unchanged.
- Successful saves produce accurate history.
- Reloading the page shows the saved database values.

This completes the **access-management module**. Your next development part is making Academy, Finance, and Institute enforce the assignments it saves.
