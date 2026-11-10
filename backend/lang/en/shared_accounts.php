<?php

declare(strict_types=1);

return [
    'member_not_friend' => 'Only your friends can be invited.',
    'already_member' => 'This user is already a member.',
    'split_sum_mismatch' => 'The split does not add up to the total amount or to 100 %.',
    'split_invalid' => 'The split is not valid.',
    'target_account_unavailable' => 'The target account must be one of your active accounts.',
    'unbalanced_ledger' => 'The balances of this account are inconsistent.',
    'balance_not_settled' => 'You can only leave once your balance is 0 EUR.',
    'open_payments_block_leave' => 'You can only leave once all your settlement payments are confirmed.',
    'book_closed' => 'This booking belongs to a closed book. Record a correction as a new booking.',
    'open_settlement_payments' => 'Open payments exist. Confirm them before starting a new settlement.',
    'payment_already_paid' => 'This payment is already marked as paid.',
    'payment_not_paid' => 'The payer has not marked this payment as paid yet.',
    'payment_already_confirmed' => 'This payment is already confirmed.',
    'settlement_description' => 'Settlement :name',
    'payer_already_set' => 'This entry already has a payer.',
    'claimed_payer_is_fixed' => 'The payer of a claimed entry is fixed. Give the claim back to release it.',
    'open_payer_needs_expense' => 'Only a one-off expense can be booked without a payer.',
    'open_entries_block_settlement' => 'Some entries have no payer yet. They must be claimed before a settlement starts.',
    'open_entries_block_leave' => 'You have a share in an entry without a payer. You can leave once it is claimed.',
    'pot_contribution_description' => 'Contribution to the pot of :name',
    'pot_payout_description' => 'Payout from the pot of :name',
    'mirror_account_needs_own_payment' => 'The card account only counts when you paid yourself.',
    'pot_already_active' => 'This shared account already has an active pot.',
    'pot_not_active' => 'This shared account has no active pot.',
    'pot_has_running_rules' => 'The pot cannot be switched off while a recurring entry still books from it. End that entry first.',
    'pot_money_blocks_last_member' => 'You are the last member. Bring the pot to 0 EUR first, then you can leave.',
    'pot_balance_not_zero' => 'The pot can only be switched off at a balance of 0 EUR.',
];
