# Docblock names need an import

## Context

Docblocks name types PHP does not know about, in `@param`, `@return`, `@var`,
`@throws` and in annotations such as `@Assert\NotBlank`. But a docblock is text:
`string`, `T` and `Order` look the same.

## Decision

A name in a docblock is a dependency only when the file says what it is: it starts
with `\`, or its first segment is imported with `use`. Any other name is ignored.

## Rejected alternatives

**Resolving short names in the file's own namespace, as PHP does for code and 1.x
for docblocks.** Measured on `vendor/`, it would add 8,320 references, and 83% name
nothing that exists, such as `PhpParser\string`. The real ones are in the same
namespace as the class that wrote them, so they would hardly change a result.

**Resolving them and filtering out a list of keywords.** No list is complete:
`@template` lets every class invent its own names.

## Consequences

- A name with several segments and no import, such as `@param Sub\Thing`, is
  missed, although it could cross a boundary. This is worth reopening when a real
  case shows up.
- Annotations are always read: 1.x's `parseCustomAnnotations` has no equivalent.
