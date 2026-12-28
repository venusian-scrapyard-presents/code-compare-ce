@template
<Column name="page" fill spacing="12" padding="20">
    <Row name="buttons" spacing="10">
        <Button name="folder" @click="chooseFolder">Choose a folder</Button>
        <Button name="folders" @click="chooseFolders">Choose folders</Button>
        <Button name="either" @click="chooseEither">Choose a file or a folder</Button>
    </Row>
    <Label name="summary" font="13 bold">{{ $summary }}</Label>
    <ScrollView name="list" fill spacing="4">
        @foreach ($entries as $place => $entry)
        <Label :key="$place" font="13">{{ $entry }}</Label>
        @endforeach
    </ScrollView>
</Column>
@endtemplate

@script
use Surface\Contracts\Toolkits\Dialogs\OpenKind;
use Surface\Contracts\Toolkits\Dialogs\OpenRequest;
use Surface\Contracts\Toolkits\Mail\Windows\OpenAnswered;

public string $summary = 'Nothing chosen yet.';

/** @var list<string> what was chosen last, in the order received */
public array $entries = [];

public function chooseFolder(): void
{
    $this->choose(new OpenRequest('Choose a folder', choose: OpenKind::FOLDERS));
}

public function chooseFolders(): void
{
    $this->choose(new OpenRequest('Choose one or more folders', choose: OpenKind::FOLDERS, several: true));
}

public function chooseEither(): void
{
    $this->choose(new OpenRequest('Choose a file or a folder', choose: OpenKind::EITHER));
}

private function choose(OpenRequest $request): void
{
    $this->openFile($request, function (OpenAnswered $answer): void {
        $this->summary = $answer->paths === []
            ? 'The panel was cancelled: nothing was chosen.'
            : count($answer->paths).' chosen.';
        $this->entries = array_map(
            static fn (int $place, string $path): string => ($place + 1).'. '.(is_dir($path) ? 'Folder' : 'File').": {$path}",
            array_keys($answer->paths),
            $answer->paths,
        );
        $this->refresh();
    });
}
@endscript
