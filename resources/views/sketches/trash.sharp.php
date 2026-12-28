@template
<Column name="page" fill spacing="12" padding="20">
    <Label name="where" fill="horizontal" font="12" wrap>{{ $this->folder() }}</Label>
    <Row name="buttons" spacing="10">
        <Button name="next" :enabled="$this->files() !== []" @click="moveNext">Move the next one to the Trash</Button>
        <Button name="missing" @click="moveMissing">Move one that is not there</Button>
        <Button name="more" @click="makeFiles">Make the files again</Button>
    </Row>
    <Label name="last" fill="horizontal" font="13 bold" wrap>{{ $last }}</Label>
    <ScrollView name="left" fill>
        <Label name="files" font="13" wrap>{{ implode("\n", $this->files()) ?: 'Nothing is left in the folder.' }}</Label>
    </ScrollView>
</Column>
@endtemplate

@script
public string $last = 'Nothing was moved yet.';

private ?string $folder = null;

/** The sketch's own folder, made with its files when it is first asked for. */
public function folder(): string
{
    if (is_null($this->folder)) {
        $this->folder = sys_get_temp_dir().'/codecompare-trash-sketch-'.bin2hex(random_bytes(4));
        mkdir($this->folder);
        $this->makeFiles();
    }

    return $this->folder;
}

/** @return list<string> the names in the folder */
public function files(): array
{
    return array_values(array_diff(scandir($this->folder()), ['.', '..']));
}

public function makeFiles(): void
{
    file_put_contents("{$this->folder()}/a file.txt", 'one');
    file_put_contents("{$this->folder()}/another.txt", 'two');

    if (! is_dir("{$this->folder()}/a folder")) {
        mkdir("{$this->folder()}/a folder");
    }

    file_put_contents("{$this->folder()}/a folder/inside.txt", 'three');
}

public function moveNext(): void
{
    $this->move($this->files()[0]);
}

public function moveMissing(): void
{
    $this->move('not there.txt');
}

private function move(string $name): void
{
    $trash = $this->window()->trash();

    if (! $trash->available()) {
        $this->last = 'This toolkit reaches no trash.';

        return;
    }

    $problem = $trash->put("{$this->folder()}/{$name}");
    $this->last = is_null($problem) ? "“{$name}” is in the Trash now." : "“{$name}” was not moved: {$problem}";
}
@endscript
