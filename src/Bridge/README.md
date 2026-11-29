# Bridge client

Plain PHP, nothing of WordPress: the engine and helpers used as libraries (`Bundled`), the blocks of the helpers (`Blocks`,
`KeptBlocks`) and their failures (`BlockUnavailable`, `Failure`).

These files are the ones of `grav-plugin-w4os` (`classes/`), with another namespace and a settings store given as an object
(`Bundled`). They are kept the same as theirs until both plugins require them from a shared package, as they already do for the
client of the engine API (`W4OS\Engine\Client\Engine`, `EngineException`) and the query of a list (`W4OS\Views\Lists`).
