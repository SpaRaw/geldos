<?php

declare(strict_types=1);

return [
    'member_not_friend' => 'Es können nur deine Freunde eingeladen werden.',
    'already_member' => 'Dieser Nutzer ist bereits Mitglied.',
    'split_sum_mismatch' => 'Die Aufteilung ergibt nicht den Gesamtbetrag bzw. 100 %.',
    'split_invalid' => 'Die Aufteilung ist ungültig.',
    'target_account_unavailable' => 'Das Zielkonto muss eines deiner aktiven Konten sein.',
    'unbalanced_ledger' => 'Die Salden dieses Kontos sind inkonsistent.',
    'balance_not_settled' => 'Du kannst erst austreten, wenn dein Saldo 0 € beträgt.',
    'open_payments_block_leave' => 'Du kannst erst austreten, wenn alle deine Ausgleichszahlungen bestätigt sind.',
    'book_closed' => 'Diese Buchung gehört zu einem abgeschlossenen Buch. Erfasse eine Korrektur als neue Buchung.',
    'open_settlement_payments' => 'Es gibt offene Zahlungen. Bestätige sie, bevor ein neuer Ausgleich startet.',
    'payment_already_paid' => 'Diese Zahlung ist bereits als bezahlt markiert.',
    'payment_not_paid' => 'Der Zahler hat diese Zahlung noch nicht als bezahlt markiert.',
    'payment_already_confirmed' => 'Diese Zahlung ist bereits bestätigt.',
    'settlement_description' => 'Ausgleich :name',
    'payer_already_set' => 'Dieser Eintrag hat bereits einen Zahler.',
    'claimed_payer_is_fixed' => 'Der Zahler eines übernommenen Eintrags bleibt fest. Gib den Eintrag zurück, um ihn freizugeben.',
    'open_payer_needs_expense' => 'Nur eine einmalige Ausgabe kann ohne Zahler gebucht werden.',
    'open_entries_block_settlement' => 'Es gibt Einträge ohne Zahler. Sie müssen erst übernommen werden, bevor ein Ausgleich startet.',
    'open_entries_block_leave' => 'Du bist an einem Eintrag ohne Zahler beteiligt. Du kannst erst austreten, wenn er übernommen ist.',
    'pot_contribution_description' => 'Einzahlung in die Kasse von :name',
    'pot_payout_description' => 'Auszahlung aus der Kasse von :name',
    'mirror_account_needs_own_payment' => 'Das Konto der Karte zählt nur, wenn du selbst bezahlt hast.',
    'pot_already_active' => 'Dieses Gemeinschaftskonto hat bereits eine aktive Gemeinschaftskasse.',
    'pot_not_active' => 'Dieses Gemeinschaftskonto hat keine aktive Gemeinschaftskasse.',
    'pot_has_running_rules' => 'Die Kasse lässt sich nicht ausschalten, solange eine wiederkehrende Buchung aus ihr läuft. Beende diese zuerst.',
    'pot_money_blocks_last_member' => 'Du bist das letzte Mitglied. Bring die Kasse erst auf 0 €, dann kannst du austreten.',
    'pot_balance_not_zero' => 'Die Gemeinschaftskasse kann nur bei einem Kassenstand von 0 € deaktiviert werden.',
];
