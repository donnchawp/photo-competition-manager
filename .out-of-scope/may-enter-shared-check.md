# may_enter() using the shared entry check

`Competition_Entry::entry_refusal()` decides who can be *added* as an entrant: by an admin, from the Entrants picker, or by registering (#325, #329). `Competition_Entry::may_enter()` decides who can upload or get upload and voting links *now*, and checks the active and grade rules in its own four lines:

```php
if ( empty( $member->active ) || ! $this->uses_grade_of( $competition, $member ) ) {
	return false;
}

if ( self::is_selected( $competition ) ) {
	return $this->entrants->has( (int) $competition->id, (int) $member->id );
}

return $this->in_type( $competition, $member );
```

The idea was to have `may_enter()` call `entry_refusal()` too, so a new entry rule can't be added in one place and missed in the other.

## Why this is out of scope

The two answer different questions, so they can't share the check as-is. In a competition for selected entrants, `may_enter()` asks "is this member an entrant?", not "is their type the competition's?". An entrant an admin later moves to another type, or leaves with no type, can still upload. Calling `entry_refusal()` would mean ignoring its `NOT_IN_TYPE` and `NO_TYPE` codes for entrants, which is more code than the two checks it would replace.

No user sees a problem: both give the right answer today. The payoff is only that a future entry rule can't be missed here, and the rules have been stable. An unpaid entry fee deliberately doesn't stop anyone entering.

If a new rule is ever added to `entry_refusal()`, check whether it should also stop someone uploading or voting, and add it to `may_enter()` if so. The upload page (`src/public/class-upload-shortcode.php`) words its message by calling `uses_grade_of()` after `may_enter()` fails, so a new rule there needs its own message too.

## Prior requests

- #330: may_enter() still checks entry rules on its own
