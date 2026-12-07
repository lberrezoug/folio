<?php

return [
    'model' => 'user',
    'plural' => 'users',
    'navigation' => 'Users',
    'status' => [
        'active' => 'Active',
        'deactivated' => 'Deactivated',
    ],
    'created_at' => 'Created on',
    'change_role' => [
        'label' => 'Change role',
        'heading' => 'Role of :name',
        'done' => 'Role changed',
    ],
    'read_only' => [
        'title' => 'Read-only access',
        'body' => 'You can view this account but not change anything. Ask the owner if you need to make a change.',
    ],
    'invoicing' => [
        'column' => 'Invoices',
        'label' => 'Invoicing right',
        'heading' => 'Invoicing right of :name',
        'description' => 'Lets this person create, issue and cancel invoices, credit notes and payments, and see the revenue book. Every action stays recorded under their name.',
        'field' => 'May handle invoices',
        'done' => 'Invoicing right updated',
    ],
    'reset_mfa' => [
        'label' => 'Reset two-factor',
        'heading' => 'Reset two-factor authentication of :name',
        'description' => 'Removes the app and the e-mail code of this account and closes its sessions. The person sets them up again at the next sign-in. Do this only after checking who is asking.',
        'done' => 'Two-factor authentication reset',
    ],
    'deactivate' => [
        'label' => 'Deactivate',
        'heading' => 'Deactivate :name',
        'description' => 'The account is kept for the history, but its sessions are closed and it can no longer sign in.',
        'done' => 'Account deactivated',
    ],
    'reactivate' => [
        'label' => 'Reactivate',
        'heading' => 'Reactivate :name',
        'done' => 'Account reactivated',
    ],
    'delete' => [
        'label' => 'Delete',
        'heading' => 'Delete :name',
        'description' => 'Only possible if this account left no trace in the log. Otherwise, deactivate it.',
        'done' => 'Account deleted',
    ],
    'invite' => [
        'label' => 'Invite',
        'heading' => 'Invite someone',
        'description' => 'A single-use link, valid for 48 h, is sent by e-mail. The person chooses their password, then sets up two-factor authentication.',
        'full_name' => 'Full name',
        'created' => 'Invitation created',
    ],
    'invitation_link' => [
        'label' => 'Invitation link',
        'description' => 'Copy this link now: it will not be shown again. It was also sent by e-mail to :email.',
        'field' => 'Link (valid 48 h, single use)',
        'copied' => 'Link copied',
    ],
    'invitations' => [
        'statuses' => [
            'accepted' => 'Accepted',
            'revoked' => 'Revoked',
            'expired' => 'Expired',
            'pending' => 'Pending',
        ],
        'model' => 'invitation',
        'plural' => 'invitations',
        'navigation' => 'Invitations',
        'empty' => 'No invitation',
        'expires_at' => 'Expires on',
        'invited_by' => 'Invited by',
        'revoke_heading' => 'Revoke this invitation',
        'revoke_description' => 'The link will no longer work.',
        'revoked' => 'Invitation revoked',
    ],
];
