# Bridge client

Plain PHP, nothing of WordPress: the engine API as a site uses it (`Engine`), the engine and helpers used as libraries (`Bundled`),
the query of a list (`Lists`), the blocks of the helpers (`Blocks`, `KeptBlocks`) and their failures.

These files are the ones of `grav-plugin-w4os` (`classes/`), with another namespace and a settings store given as an object
(`Bundled`). They are kept the same as theirs until both plugins require them from one shared package.
