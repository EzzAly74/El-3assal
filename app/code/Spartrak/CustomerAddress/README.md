# Spartrak_CustomerAddress

Adds `additional_phone` (رقم اضافي) to customer addresses, quote addresses and
order addresses.

Figma's add-address form asks for a second contact number — desktop modal
`557:4731`, mobile bottom sheet `687:15189`. In this market a delivery is
routinely arranged with whoever answers, so it is a real fulfilment field.

## Not `fax`

`fax` is an unused core column of roughly the right shape. Reusing it would
mean the admin labels a phone number "Fax", every export carries it as a fax,
and the next developer has to be told. A column costs nothing and says what it
is.

## A static column, like every other address field

`telephone`, `city`, `company` and `postcode` are all real columns on
`customer_address_entity` with `backend_type = static`. This follows them, so
no EAV join is added to a path the checkout renders on every load, and the
value behaves like `telephone` everywhere that already handles addresses.

Three parts are required and do different jobs:

- `etc/db_schema.xml` creates the columns.
- `Setup/Patch/Data/AddAdditionalPhoneAttribute` creates the EAV attribute row
  and lists the forms it appears on.
- `Setup/Patch/Data/AssignAdditionalPhoneToAddressSet` puts that attribute into
  the address **attribute set**.

Declaring `backend_type` as `varchar` instead of `static` would make Magento
write to `customer_address_entity_varchar` while the column stayed empty — with
no error anywhere.

## The attribute set, which is the part that was missing

Reported as "the additional number is not saved", and it was exactly that: the
field rendered on both forms, was typed into, was posted, and was then discarded
in silence.

`EavSetup::addAttribute()` assigns a new attribute to the entity's attribute
sets only when `!empty($attr['group']) || empty($attr['user_defined'])`. The
first patch passes `user_defined => true` and no `group`, so neither half holds
and no row is written to `eav_entity_attribute`. From there:

`AddressMetadata::getAllAttributesMetadata()` → `getAllAttributeCodes(…, ATTRIBUTE_SET_ID_ADDRESS)`
→ `Eav\Model\Config::getEntityAttributes()`, which for a non-zero set id runs
`setAttributeSetFilter()` — a join on that missing row. So
`getCustomAttributesMetadata()` never lists the code, and
`AbstractExtensibleObject::setCustomAttribute()` — which ends in an `in_array`
guard and returns `$this` either way — becomes a no-op that every caller reads
as success. `DataObjectHelper::populateWithArray()` funnels every non-setter key
through exactly that method, so **both** writers lost the value identically: My
Account (core's `customer/address/formPost`) and the checkout's
`Spartrak\Checkout\Controller\Address\Save`.

Rendering does **not** go through the set. Both forms are built from
`loadAttributesCollection($entity, $formCode)`, which filters on
`customer_form_attribute`, i.e. on `used_in_forms`. That is why the field was on
screen the whole time it had nowhere to land, and why this read as a frontend
bug.

The same gate runs in reverse: `Address::getDataModel()` populates through the
same helper, so a stored value would not have come back into the edit form
either. One row fixes both directions.

It is a second patch, not an edit to the first: the first has already run
everywhere, so its class name is in `patch_list` and Magento will not run it
again whatever it says.

## Four pieces, and why each is load-bearing

Beyond the registration above, the value crosses four boundaries, and it
disappears **silently** at a different one if any piece is missing:

| Piece | Without it |
|---|---|
| `used_in_forms` in the data patch | field never renders |
| the attribute-set row | field renders, value is dropped by `setCustomAttribute()` — see above |
| `Plugin\ScopeAdditionalPhoneToCustomAttributes` | browser drops it before the request — `new-customer-address.js` maps a hardcoded field list, and `custom_attributes` is its only extension point |
| `Plugin\AllowAdditionalPhoneOnQuoteAddress` | `Quote\Address::setCustomAttribute()` rejects it — core's `CustomAttributeList` is a hardcoded `return []` |
| `Observer\FlattenAdditionalPhone` | accepted but never written — `quote_address` is a flat table and `setCustomAttribute` only touches `_data['custom_attributes']` |

None of the four produces an error when absent. That is why they are documented
together here as well as on each class.

The **customer** address needs no equivalent of the observer: it is a real EAV
entity and `AddressRepository` already flattens custom attributes on save.

## Travelling with the order

`etc/fieldset.xml` mirrors core's declarations for `telephone` exactly — saved
address → quote, quote → order, order → address book, and order → quote on
reorder. Anything less gives a field that survives some journeys and vanishes on
others, which is worse than not having it.

## The second job: `city` is derived from the governorate

Figma's form (`557:5173`) collects a governorate and no city. Magento's
`Address\Validator\General` **requires** a city, so hiding the field would give
a form that looks right and cannot be submitted.

`Model\GovernorateCity` fills `city` from the chosen governorate, driven by
`Observer\FillCityFromGovernorate` on `customer_address_save_before` and
`sales_quote_address_save_before` — every door an address is written through,
not just the checkout's. In Egypt the governorate *is* the city-level division
for addressing, so the result is a correct address rather than a placeholder
that satisfies a validator.

### It re-derives on edit, and that is the whole subtlety

The first version stopped at "city is not empty, leave it alone", which broke on
the ordinary path of **editing** an address: change the governorate from
المنوفية to القاهرة and the region moved while the city did not, so the row held
two different governorates at once and the checkout's address card printed both
on one line.

A derived city is now told apart from a real one by comparing it to the
governorate the address had **before** this save (`getOrigData('region_id')`):

| city | what happens |
|---|---|
| empty | filled from the governorate |
| the current governorate's name | already correct, left alone |
| the *previous* governorate's name | re-derived — it was ours |
| anything else | somebody chose it; untouched |

This is why it must stay a `*_save_before` observer: after the save there is
nothing left to compare against.

## Both numbers are Egyptian mobile numbers

`Model\Validator\PhoneNumbers` is registered on Magento's own
`Customer\Model\Address\CompositeValidator` (`etc/di.xml`) and covers the pair:

| field | rule |
|---|---|
| `telephone` (رقم الموبايل) | required — by core's `Validator\General` — **and** a reachable Egyptian mobile |
| `additional_phone` (رقم اضافي) | optional; a reachable Egyptian mobile when given |

**Neither had a format rule before.** `additional_phone` is registered with
`validate_rules {"max_text_length":32}`, and
`Customer\Model\Metadata\Form\Text::validateLength()` only applies a length rule
when an `input_validation` rule is *also* present — which it is not — so the
column took any 32 characters: a name, an email, half a sentence. `telephone`
had only core's not-empty check, so `n/a` and Cairo landlines saved onto a store
whose entire delivery process is a phone call.

One class for two fields because it is one question asked twice. Restating
`required` for `telephone` is deliberately *not* done: `Validator\General` is on
the same composite and already rejects an empty one, and a second rule would
print two messages for one empty box.

**The rule is Spartrak_CustomerAuth's `Phone\Normalizer`, not a regex of our
own.** That class is the store's single definition of a usable mobile number — it
guards sign-up, sign-in and the phone-change OTP, where the number *is* the
account identity. It folds Arabic-Indic and Persian digits, understands `01…`,
`+20…` and `0020…`, and requires a carrier prefix that can receive an SMS.
Writing a second answer here would be two answers to one question, and they
would drift the first time a prefix is added.

### The client side mirrors it, from one place

Previously there was none, on the stated reasoning that a hand-written regex in
a `data-validate` attribute could not fold Arabic-Indic digits without becoming
unreadable. True of a regex — so the rule is not one.
`Spartrak_CustomerAuth/js/phone/egyptian-mobile` does the fold properly and is
the single client-side predicate, registered with **both** of Magento's
validation registries by that module's `requirejs-config.js`:

| registry | used by |
|---|---|
| `mage/validation` | the account address form's `data-validate` |
| `Magento_Ui/js/lib/validation/validator` | the checkout address form's jsLayout `validation` |

Two registrations, because core has two registries; one rule, because both
adapters are three lines around the same module. The login/registration modal
calls the same predicate — it used to own a private copy, which is precisely why
the address forms had nothing.

The server stays the authority. The browser copy saves a round trip on a typo
and puts the message under the field the shopper is looking at.

**One registration covers every door,** because `AbstractAddress::validate()` is
inherited by both address models: `AddressRepository::save()` validates a
customer address before saving it (the account dialog, the checkout's
`Spartrak\Checkout\Controller\Address\Save`, the admin customer form, the REST
API), and `QuoteValidator::validateBeforeSubmit()` validates the quote's shipping
and billing addresses at place-order. A repository plugin would have missed the
quote; a `*_save_before` observer fires after the repository has already
validated — the sequencing trap recorded on `Plugin\FillCityOnAddressRepositorySave`.
