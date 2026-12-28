@template
<Column name="page" fill spacing="12" padding="20">
    <Row name="buttons" spacing="10">
        <Button name="copy" @click="copyTime">Copy the time</Button>
        <Button name="paste" @click="paste">Paste</Button>
    </Row>
    <Row name="source" fill="horizontal" spacing="10">
        <TextInput name="field" :value="$field" placeholder="Text to copy" fill="horizontal" @change="typed" />
        <Button name="copyField" @click="copyField">Copy the field</Button>
    </Row>
    <Label name="last" font="13 bold">{{ $last }}</Label>
    <ScrollView name="pasted" fill>
        <Label name="text" font="13" wrap>{{ $pasted }}</Label>
    </ScrollView>
</Column>
@endtemplate

@script
public string $field = 'Text to copy, with an é in it';

public string $last = 'Nothing copied or pasted yet.';

/** The text last read from the clipboard. */
public string $pasted = '';

public function typed(string $text): void
{
    $this->field = $text;
}

public function copyTime(): void
{
    $this->copy(date('H:i:s'));
}

public function copyField(): void
{
    $this->copy($this->field);
}

public function paste(): void
{
    $text = $this->clipboard()->readText();
    $this->pasted = $text ?? '';
    $this->last = is_null($text)
        ? 'There is no text on the clipboard.'
        : 'Pasted '.mb_strlen($text).' characters:';
}

private function copy(string $text): void
{
    $this->last = $this->clipboard()->writeText($text)
        ? "Copied: {$text}"
        : 'The clipboard did not take the text.';
}
@endscript
